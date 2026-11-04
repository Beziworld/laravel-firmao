<?php

declare(strict_types=1);

use Beziworld\Firmao\Exceptions\ApiException;
use Beziworld\Firmao\Exceptions\RateLimitExceeded;
use Beziworld\Firmao\Facades\Firmao;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

it('reads a page with Basic authentication, paging, sorting and the data format', function (): void {
    Http::fake([API . 'customers*' => Http::response(loadFixture('customers'))]);

    $page = Firmao::customers()->page(['start' => 0, 'limit' => 50, 'sort' => 'name', 'dir' => 'ASC']);

    expect($page->count())->toBe(2)
        ->and($page->total())->toBe(2)
        ->and($page->items[1]->name)->toBe('KOMP-SERVICE Jan Kowalski');

    Http::assertSent(fn(Request $request): bool => $request->method() === 'GET'
        && $request->url() === API . 'customers?start=0&limit=50&sort=name&dir=ASC&dataFormat=MEDIUM'
        && hasBasicAuth($request)
        && $request->hasHeader('Accept', 'application/json'));
});

it('finds a record by id with the id(eq) filter', function (): void {
    Http::fake([API . 'tasks*' => Http::response(loadFixture('tasks'))]);

    $task = Firmao::tasks()->find(50033);

    expect($task?->name)->toBe('Przykładowe zadanie');

    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'tasks?start=0&limit=1&id(eq)=50033&dataFormat=MEDIUM');
});

it('returns null for a missing record and throws in findOrFail', function (): void {
    Http::fake([API . 'projects*' => Http::response(['data' => [], 'totalSize' => 0])]);

    expect(Firmao::projects()->find(1))->toBeNull()
        ->and(fn() => Firmao::projects()->findOrFail(1))->toThrow(Beziworld\Firmao\Exceptions\RecordNotFound::class);
});

it('builds fluent queries bound to a resource', function (): void {
    Http::fake([API . 'contacts*' => Http::response(loadFixture('contacts'))]);

    $contacts = Firmao::contacts()->where('customer', 50)->orderBy('firstName')->limit(10)->get();

    expect($contacts[0]->fullName())->toBe('Anna Wojewódzka');

    Http::assertSent(fn(Request $request): bool => $request->url() === API . 'contacts?limit=10&sort=firstName&dir=ASC&customer(eq)=50&dataFormat=MEDIUM');
});

it('walks every page lazily until a short page', function (): void {
    $rows = static fn(int $from, int $to): array => array_map(static fn(int $id): array => ['id' => $id, 'name' => 'P' . $id], range($from, $to));

    Http::fake([
        API . 'products?start=0&*' => Http::response(['data' => $rows(1, 2), 'totalSize' => -1]),
        API . 'products?start=2&*' => Http::response(['data' => $rows(3, 4), 'totalSize' => -1]),
        API . 'products?start=4&*' => Http::response(['data' => $rows(5, 5), 'totalSize' => -1]),
    ]);

    $ids = Firmao::products()->lazy([], 2)->map(static fn($product): int => $product->id)->all();

    expect($ids)->toBe([1, 2, 3, 4, 5]);
    Http::assertSentCount(3);
});

it('stops paging when totalSize is reached', function (): void {
    Http::fake([API . 'customers*' => Http::response(loadFixture('customers'))]);

    expect(Firmao::customers()->lazy([], 2)->count())->toBe(2);
    Http::assertSentCount(1);
});

it('turns error bodies into ApiException with the documented fields', function (): void {
    Http::fake([API . 'tasks' => Http::response(['errorCode' => 'entityNotFoundForId', 'field' => 'project', 'rejectedValue' => '50', 'additionalInfo' => ['id' => '50', 'cls' => 'project']], 400)]);

    try {
        Firmao::tasks()->create(['name' => 'Zadanie', 'project' => 50]);
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->httpStatus())->toBe(400)
            ->and($exception->errorCode())->toBe('entityNotFoundForId')
            ->and($exception->field())->toBe('project')
            ->and($exception->rejectedValue())->toBe('50')
            ->and($exception->additionalInfo())->toBe(['id' => '50', 'cls' => 'project'])
            ->and($exception->isNotFound())->toBeTrue()
            ->and($exception->operation())->toBe('POST tasks')
            ->and($exception->getMessage())->toContain('entityNotFoundForId (field project, value 50)');
    }
});

it('reports duplicates with the id of the existing record', function (): void {
    Http::fake([API . 'customers' => Http::response(['errorCode' => 'duplicateValueFoundException', 'objectName' => 'customer', 'fieldName' => 'nipNumber', 'duplicateValues' => [['lineNumber' => -1, 'objectId' => 51, 'value' => '7291077843']]], 409)]);

    try {
        Firmao::customers()->create(['name' => 'KOMP-SERVICE', 'nipNumber' => '7291077843']);
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isDuplicate())->toBeTrue()
            ->and($exception->isConflict())->toBeTrue()
            ->and($exception->field())->toBe('nipNumber')
            ->and($exception->duplicateIds())->toBe([51]);
    }

    Http::assertSentCount(1);
});

it('recognises rejected credentials (401 userNotFound)', function (): void {
    Http::fake([API . '*' => Http::response(['errorCode' => 'userNotFound'], 401, ['WWW-Authenticate' => 'X-Basic realm="Firmao"'])]);

    try {
        Firmao::ping();
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isAuthenticationError())->toBeTrue()
            ->and($exception->isRetryable())->toBeFalse();
    }

    Http::assertSentCount(1);
});

it('explains the HTML 404 page returned for an unknown organization', function (): void {
    Http::fake([API . '*' => Http::response('<!DOCTYPE html><html><head><title>404</title></head></html>', 404, ['Content-Type' => 'text/html'])]);

    expect(fn() => Firmao::ping())->toThrow(ApiException::class, 'organization identifier or the resource path is unknown');
});

it('retries reads after HTTP 429 using Retry-After', function (): void {
    Http::fake([API . 'products*' => Http::sequence()
        ->push(['errorCode' => 'tooManyRequests'], 429, ['Retry-After' => '3'])
        ->push(loadFixture('products'))]);

    expect(Firmao::products()->list())->toHaveCount(2);

    Http::assertSentCount(2);
    Sleep::assertSlept(fn($duration): bool => (int) $duration->totalMilliseconds === 3000);
});

it('retries reads after server errors and connection failures', function (): void {
    Http::fake([API . 'offers*' => Http::sequence()
        ->pushResponse(Http::failedConnection())
        ->push('', 502)
        ->push(loadFixture('offers'))]);

    expect(Firmao::offers()->list())->toHaveCount(2);
    Http::assertSentCount(3);
});

it('never retries writes and exposes Retry-After on 429', function (): void {
    Http::fake([API . 'customers' => Http::response('', 429, ['Retry-After' => '20'])]);

    try {
        Firmao::customers()->create(['name' => 'Test']);
        $this->fail('Expected an exception.');
    } catch (RateLimitExceeded $exception) {
        expect($exception->retryAfter())->toBe(20)
            ->and($exception->isRateLimited())->toBeTrue();
    }

    Http::assertSentCount(1);
});

it('wraps connection failures of writes without retrying', function (): void {
    Http::fake([API . 'salesnotes' => Http::failedConnection()]);

    try {
        Firmao::salesNotes()->create(['description' => 'Test', 'type' => 'NOTE', 'customer' => 51]);
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isTransportError())->toBeTrue()
            ->and($exception->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }

    Http::assertSentCount(1);
});

it('sends any request through request() without changing the body', function (): void {
    Http::fake([API . 'reminders/7' => Http::response('', 200)]);

    expect(Firmao::request('delete', 'reminders/7'))->toBe([]);
    Http::assertSent(fn(Request $request): bool => $request->method() === 'DELETE' && hasBasicAuth($request));
});

it('throttles requests with the shared cache rate limiter', function (): void {
    config()->set('firmao.throttle', 2);
    app()->forgetInstance(Beziworld\Firmao\FirmaoManager::class);
    Firmao::clearResolvedInstances();
    Http::fake([API . '*' => Http::response(['data' => [], 'totalSize' => 0])]);

    Firmao::customers()->list();
    Firmao::customers()->list();
    Sleep::assertNeverSlept();

    Firmao::customers()->list();
    Sleep::assertSleptTimes(1);
});
