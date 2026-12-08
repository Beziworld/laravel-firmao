<?php

declare(strict_types=1);

use Beziworld\Firmao\Data\DocumentLine;
use Beziworld\Firmao\Exceptions\ApiException;
use Beziworld\Firmao\Facades\Firmao;
use Beziworld\Firmao\FirmaoConfig;
use Beziworld\Firmao\FirmaoManager;
use Beziworld\Firmao\Support\HttpLogger;
use Beziworld\Firmao\Support\RetryPolicy;
use Beziworld\Firmao\Testing\FirmaoFake;
use Beziworld\Firmao\Tests\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

function refreshFirmao(): void
{
    app()->forgetInstance(FirmaoManager::class);
    Firmao::clearResolvedInstances();
}

it('reads the retry settings and keeps the former keys working', function (): void {
    $base = ['organization' => 'acme', 'login' => 'l', 'password' => 'p'];

    expect(FirmaoConfig::fromArray($base)->retryPolicy())
        ->attempts->toBe(3)->sleepMilliseconds->toBe(1000)->maxWaitSeconds->toBe(60)
        ->and(FirmaoConfig::fromArray($base + ['retry' => ['attempts' => 5, 'sleep' => 200]])->retryPolicy())
        ->attempts->toBe(5)->sleepMilliseconds->toBe(200)
        ->and(FirmaoConfig::fromArray($base + ['retry' => ['attempts' => 5], 'retries' => 0, 'retry_delay' => 50])->retryPolicy())
        ->attempts->toBe(1)->sleepMilliseconds->toBe(50);
});

it('gives up after the configured attempts', function (): void {
    config()->set('firmao.retry.attempts', 2);
    refreshFirmao();
    Http::fake([API . '*' => Http::response('', 503)]);

    expect(fn() => Firmao::customers()->list())->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('firmao.retry.attempts', 1);
    refreshFirmao();
    Http::fake([API . '*' => Http::response('', 500)]);

    expect(fn() => Firmao::customers()->list())->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('does not retry client errors', function (): void {
    Http::fake([API . '*' => Http::response(['errorCode' => 'invalidValue'], 400)]);

    expect(fn() => Firmao::customers()->list())->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('does not retry creating an invoice', function (): void {
    Http::fake([API . '*' => Http::response('', 503)]);

    expect(fn() => Firmao::transactions()->createInvoice(['customer' => 50], [DocumentLine::text('Usługa', 1, '100', 23)]))
        ->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('classifies transient failures and caps delays', function (): void {
    $policy = new RetryPolicy(3, 200, 1);

    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RequestException(new Response(new GuzzleHttp\Psr7\Response(429)))))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RequestException(new Response(new GuzzleHttp\Psr7\Response(404)))))->toBeFalse()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse()
        ->and($policy->shouldRetry(1, null))->toBeTrue()
        ->and($policy->shouldRetry(3, 503))->toBeFalse()
        ->and($policy->delay(2))->toBe(400)
        ->and($policy->delay(1, 30))->toBe(1000);
});

it('logs requests to the configured channel without credentials or personal filters', function (): void {
    config()->set('firmao.log.channel', 'firmao-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'Firmao API request'
        && $context['method'] === 'GET'
        && $context['url'] === API . 'customers?start=0&limit=1&nipNumber(eq)=***&dataFormat=MEDIUM'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), TestCase::PASSWORD));
    Log::shouldReceive('channel')->with('firmao-test')->andReturn($logger);
    refreshFirmao();
    Http::fake([API . '*' => Http::response(['data' => [], 'totalSize' => 0])]);

    expect(Firmao::customers()->page(['start' => 0, 'limit' => 1, 'nipNumber(eq)' => '1060000062'])->count())->toBe(0);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?apiKey=abc&page=2&email(eq)=a@b.pl'))
        ->toBe('https://api.test/v1/x?apiKey=***&page=2&email(eq)=***')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    config()->set('firmao.log.channel', 'stack');
    Artisan::call('about', ['--only' => 'firmao', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['firmao'])->toMatchArray(['default_connection' => 'default', 'connections' => 1, 'throttle' => 'disabled', 'log_channel' => 'stack'])
        ->and($about['firmao']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain(TestCase::PASSWORD);
});

it('reports missing credentials in the about command', function (): void {
    config()->set('firmao.connections.default.password', null);
    config()->set('firmao.throttle', 60);
    Artisan::call('about', ['--only' => 'firmao', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['firmao']['credentials'])->toContain('MISSING')
        ->and($about['firmao']['throttle'])->toBe('60 requests per minute');
});

it('pings the API', function (): void {
    Firmao::fake();

    $this->artisan('firmao:ping')->expectsOutputToContain('default: OK')->assertSuccessful();
});

it('reports a failed ping', function (): void {
    Http::fake([API . '*' => Http::response(['errorCode' => 'userNotFound'], 401)]);

    $this->artisan('firmao:ping')->expectsOutputToContain('Check FIRMAO_LOGIN')->assertFailed();
});

it('fakes reads, writes and reports', function (): void {
    Firmao::fake();

    $customer = Firmao::customers()->first();
    $created = Firmao::customers()->create(['name' => 'ACME']);
    $invoice = Firmao::transactions()->createInvoice(['customer' => 7001], [DocumentLine::text('Usługa', 1, '100', 23)]);
    $updated = Firmao::customers()->update(7001, ['name' => 'ACME 2']);

    expect($customer?->name)->toBe('Przykładowa Firma sp. z o.o.')
        ->and($created->createdId('customer'))->toBe(1001)
        ->and($invoice->createdId('transaction'))->toBe(1001)
        ->and($updated->entries[0]->objectId)->toBe(7001)
        ->and(Firmao::products()->list())->toBe([])
        ->and(Firmao::transactions()->pdf(1001)->contents)->toStartWith('%PDF')
        ->and(Firmao::request('DELETE', 'reminders/7'))->toBe([]);

    Firmao::assertCreated('customers', fn(array $body): bool => $body['name'] === 'ACME');
    Firmao::assertInvoiceCreated(fn(array $body): bool => $body['customer'] === 7001);
    Firmao::assertSent(fn(Request $request): bool => hasBasicAuth($request));
    Firmao::assertSentCount(7);

    expect(Firmao::recorded(fn(Request $request): bool => $request->method() === 'PUT'))->toHaveCount(1);
});

it('accepts response overrides', function (): void {
    Firmao::fake(['customers*' => ['data' => [], 'totalSize' => 0], 'invoicenumbers/next*' => '"X/1"']);

    expect(Firmao::customers()->first())->toBeNull()
        ->and(Firmao::request('GET', 'invoicenumbers/next'))->toBe(['value' => 'X/1']);
});

it('covers every configured host and organization', function (): void {
    config()->set('firmao.connections.second', ['organization' => 'https://firmao.example.test/beta', 'login' => 'a', 'password' => 'b']);
    Firmao::fake();

    Firmao::connection('second')->customers()->list();

    Firmao::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://firmao.example.test/beta/svc/v1/customers'));
    expect(FirmaoFake::baseUrlsFrom(['base_url' => 'https://x.test/', 'connections' => ['a' => ['base_url' => 'https://y.test'], 'b' => 'skip']]))
        ->toBe(['https://x.test', 'https://y.test']);
});

it('fails assertions when nothing matches', function (): void {
    Firmao::fake();
    Firmao::assertNothingSent();
    Firmao::assertNotSent();

    expect(fn() => Firmao::assertCreated('customers'))->toThrow(AssertionFailedError::class)
        ->and(fn() => Firmao::assertInvoiceCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => Firmao::assertSent())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    Firmao::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    Firmao::assertNothingSent();
});
