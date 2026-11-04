<?php

declare(strict_types=1);

use Beziworld\Firmao\Tests\TestCase;
use Illuminate\Http\Client\Request;

uses(TestCase::class)->in('Unit', 'Feature');

const API = 'https://system.firmao.pl/acme/svc/v1/';

/**
 * Decoded JSON fixture from tests/Fixtures.
 *
 * @return array<string, mixed>
 */
function loadFixture(string $name): array
{
    $json = file_get_contents(__DIR__ . '/Fixtures/' . $name . '.json');

    return json_decode((string) $json, true, flags: JSON_THROW_ON_ERROR);
}

/**
 * First record of a list fixture.
 *
 * @return array<string, mixed>
 */
function record(string $name, int $index = 0): array
{
    return loadFixture($name)['data'][$index];
}

/**
 * Whether the request carries the Basic credentials of the test configuration.
 */
function hasBasicAuth(Request $request): bool
{
    return $request->header('Authorization') === ['Basic ' . base64_encode(TestCase::LOGIN . ':' . TestCase::PASSWORD)];
}

/**
 * Decoded JSON body of a request.
 *
 * @return array<array-key, mixed>
 */
function sentJson(Request $request): array
{
    $decoded = json_decode($request->body(), true);

    return is_array($decoded) ? $decoded : [];
}
