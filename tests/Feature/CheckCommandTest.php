<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

it('reports a working connection', function (): void {
    Http::fake([API . 'customers*' => Http::response(loadFixture('customers'))]);

    $this->artisan('firmao:check')
        ->expectsOutputToContain('default: OK (https://system.firmao.pl/acme/svc/v1, organization "acme", 2 customers)')
        ->assertSuccessful();
});

it('explains rejected credentials', function (): void {
    Http::fake([API . '*' => Http::response(['errorCode' => 'userNotFound'], 401)]);

    $this->artisan('firmao:check')
        ->expectsOutputToContain('Check FIRMAO_LOGIN and FIRMAO_PASSWORD')
        ->assertFailed();
});

it('checks every connection and explains an unknown organization', function (): void {
    config()->set('firmao.connections.second', ['organization' => 'nope', 'login' => 'a', 'password' => 'b']);
    Http::fake([
        API . '*' => Http::response(['data' => [], 'totalSize' => -1]),
        'https://system.firmao.pl/nope/*' => Http::response('<html>404</html>', 404),
    ]);

    $this->artisan('firmao:check', ['--all' => true])
        ->expectsOutputToContain('default: OK')
        ->expectsOutputToContain('Check FIRMAO_ORGANIZATION')
        ->assertFailed();
});
