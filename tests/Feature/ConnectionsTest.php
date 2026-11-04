<?php

declare(strict_types=1);

use Beziworld\Firmao\Exceptions\InvalidConfiguration;
use Beziworld\Firmao\Facades\Firmao;
use Beziworld\Firmao\FirmaoClient;
use Beziworld\Firmao\FirmaoConfig;
use Beziworld\Firmao\FirmaoManager;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    config()->set('firmao.connections.second', [
        'organization' => 'beta',
        'login' => 'api@beta.test',
        'password' => 'beta-secret',
        'page_size' => 100,
    ]);
});

it('resolves named connections with their own credentials and shared options', function (): void {
    Http::fake(['https://system.firmao.pl/beta/svc/v1/*' => Http::response(['data' => [], 'totalSize' => 0])]);

    $client = Firmao::connection('second');
    $client->ping();

    expect($client->connectionName())->toBe('second')
        ->and($client->config()->pageSize)->toBe(100)
        ->and($client->config()->retryDelay)->toBe(0)
        ->and(Firmao::connectionNames())->toBe(['default', 'second'])
        ->and(Firmao::connection('second'))->toBe($client);

    Http::assertSent(fn(Request $request): bool => $request->header('Authorization') === ['Basic ' . base64_encode('api@beta.test:beta-secret')]);
});

it('creates clients for runtime tenant credentials', function (): void {
    Http::fake(['https://system.firmao.pl/tenant-42/svc/v1/*' => Http::response(['data' => [], 'totalSize' => 0])]);

    $client = Firmao::using(['organization' => 'tenant-42', 'login' => 'api@tenant.test', 'password' => 'tenant-secret']);
    $client->customers()->list();

    expect($client->connectionName())->toBeNull()
        ->and($client->config()->timezone)->toBe('Europe/Warsaw');
    Http::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://system.firmao.pl/tenant-42/svc/v1/customers'));
});

it('accepts a ready configuration object', function (): void {
    $client = Firmao::using(new FirmaoConfig('gamma', 'login', 'password'));

    expect($client->config()->apiUrl())->toBe('https://system.firmao.pl/gamma/svc/v1');
});

it('rejects unknown connections', function (): void {
    Firmao::connection('missing');
})->throws(InvalidConfiguration::class, 'missing');

it('binds the default client and configuration in the container', function (): void {
    expect(app(FirmaoClient::class)->config()->organization)->toBe('acme')
        ->and(app(FirmaoConfig::class)->login)->toBe('api@acme.test')
        ->and(app(FirmaoManager::class))->toBe(app(FirmaoManager::class));
});

it('supports a single-organization configuration without connections', function (): void {
    config()->set('firmao.connections', []);
    config()->set('firmao.organization', 'solo');
    config()->set('firmao.login', 'solo-login');
    config()->set('firmao.password', 'solo-password');
    app(FirmaoManager::class)->purge();

    expect(Firmao::connection()->config()->organization)->toBe('solo');
});
