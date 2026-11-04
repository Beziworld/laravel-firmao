<?php

declare(strict_types=1);

use Beziworld\Firmao\Exceptions\InvalidConfiguration;
use Beziworld\Firmao\FirmaoConfig;

it('builds the API root from the organization identifier', function (): void {
    $config = FirmaoConfig::fromArray(['organization' => 'stellis', 'login' => 'j.smith@stellis.bis', 'password' => '123456']);

    expect($config->apiUrl())->toBe('https://system.firmao.pl/stellis/svc/v1')
        ->and($config->pageSize)->toBe(500)
        ->and($config->dataFormat)->toBe('MEDIUM')
        ->and($config->timezone)->toBe('Europe/Warsaw')
        ->and($config->throttlePerMinute)->toBe(60);
});

it('accepts an address copied from the browser as the organization', function (): void {
    $config = FirmaoConfig::fromArray(['organization' => 'https://system.firmao.pl/acme/web/index.html', 'login' => 'a', 'password' => 'b']);

    expect($config->organization)->toBe('acme')
        ->and($config->baseUrl)->toBe('https://system.firmao.pl');
});

it('names the missing environment variable', function (array $config, string $env): void {
    expect(fn() => FirmaoConfig::fromArray($config))->toThrow(InvalidConfiguration::class, $env);
})->with([
    'organization' => [['login' => 'a', 'password' => 'b'], 'FIRMAO_ORGANIZATION'],
    'login' => [['organization' => 'acme', 'password' => 'b'], 'FIRMAO_LOGIN'],
    'password' => [['organization' => 'acme', 'login' => 'a', 'password' => ''], 'FIRMAO_PASSWORD'],
]);

it('disables throttling and the data format when they are empty', function (): void {
    $config = FirmaoConfig::fromArray(['organization' => 'acme', 'login' => 'a', 'password' => 'b', 'throttle' => 0, 'data_format' => '', 'page_size' => '1000']);

    expect($config->throttlePerMinute)->toBeNull()
        ->and($config->dataFormat)->toBeNull()
        ->and($config->pageSize)->toBe(1000);
});
