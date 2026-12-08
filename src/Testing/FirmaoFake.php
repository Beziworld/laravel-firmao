<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Testing;

use Beziworld\Firmao\FirmaoConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the Firmao client.
 *
 * It works at the HTTP layer: it registers canned Firmao responses on the
 * application's HTTP client factory, so the real client, its payload
 * preparation and its data objects run unchanged while no request leaves the
 * test. Every organization on every configured Firmao host is answered: reads
 * return one customer or an empty page, creations return a change log with a
 * CREATE entry, updates a change log with a CHANGE entry and reports a PDF.
 * Assertions inspect only the requests sent to the Firmao REST API.
 */
final class FirmaoFake
{
    private const string API_SEGMENT = '/svc/v1/';

    /** @var list<string> */
    private readonly array $baseUrls;

    /**
     * @param list<string> $baseUrls Firmao hosts such as https://system.firmao.pl.
     */
    public function __construct(private readonly HttpFactory $http, array $baseUrls = [])
    {
        $this->baseUrls = array_values(array_unique([FirmaoConfig::DEFAULT_BASE_URL, ...array_map(static fn(string $url): string => rtrim($url, '/'), $baseUrls)]));
    }

    /**
     * Firmao hosts found in the "firmao" configuration: the shared base URL and those of every connection.
     *
     * @param array<array-key, mixed> $config
     * @return list<string>
     */
    public static function baseUrlsFrom(array $config): array
    {
        $sources = [$config];

        foreach (is_array($config['connections'] ?? null) ? $config['connections'] : [] as $connection) {
            if (is_array($connection)) {
                $sources[] = $connection;
            }
        }

        $urls = [];

        foreach ($sources as $source) {
            if (is_string($source['base_url'] ?? null) && preg_match('#^https?://[^/]+#i', $source['base_url'], $match) === 1) {
                $urls[] = $match[0];
            }

            if (is_string($source['organization'] ?? null) && preg_match('#^https?://[^/]+#i', $source['organization'], $match) === 1) {
                $urls[] = $match[0];
            }
        }

        return $urls;
    }

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|string|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by a path below /svc/v1/, such as "customers*" or "transactions/*". An array
     *        becomes a JSON response and a string a raw body, both with HTTP 200.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses as $path => $response) {
            foreach ($this->baseUrls as $baseUrl) {
                $stubs[$baseUrl . '/*' . self::API_SEGMENT . ltrim($path, '/')] = is_array($response) || is_string($response)
                    ? HttpFactory::response($response)
                    : $response;
            }
        }

        foreach ($this->baseUrls as $baseUrl) {
            $stubs[$baseUrl . '/*' . self::API_SEGMENT . '*'] = self::respond(...);
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one Firmao request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching Firmao request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected Firmao request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d Firmao requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a record of the resource (for example "customers") was created, optionally matching the sent body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertCreated(string $resource, ?Closure $callback = null): void
    {
        $resource = strtolower(trim($resource, '/'));

        PHPUnit::assertTrue(
            $this->recorded(static fn(Request $request): bool => $request->method() === 'POST'
                && strtolower(self::path($request)) === $resource
                && ($callback === null || $callback(self::body($request))))->isNotEmpty(),
            sprintf('No matching Firmao "%s" record was created.', $resource),
        );
    }

    /**
     * Asserts that an invoice (a transaction of type INVOICE) was created, optionally matching the sent body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertInvoiceCreated(?Closure $callback = null): void
    {
        $this->assertCreated('transactions', static fn(array $body): bool => ($body['type'] ?? null) === 'INVOICE'
            && ($callback === null || $callback($body)));
    }

    /**
     * Requests sent to the Firmao REST API, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): string => strtolower((string) parse_url($url, PHP_URL_HOST)), $this->baseUrls);

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(strtolower((string) parse_url($request->url(), PHP_URL_HOST)), $hosts, true)
                && str_contains((string) parse_url($request->url(), PHP_URL_PATH), self::API_SEGMENT)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * Default answer for every path below /svc/v1/.
     */
    private static function respond(Request $request): PromiseInterface
    {
        $path = self::path($request);
        $segments = explode('/', $path);
        $resource = strtolower($segments[0]);

        return match ($request->method()) {
            'GET' => match (true) {
                $resource === 'reports' => HttpFactory::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf']),
                $resource === 'invoicenumbers' && ($segments[1] ?? '') === 'next' => HttpFactory::response('"FV/1/2026"'),
                $resource === 'customers' && count($segments) === 1 => HttpFactory::response(['data' => [self::customer()], 'totalSize' => 1]),
                default => HttpFactory::response(['data' => [], 'totalSize' => 0]),
            },
            'POST' => str_ends_with($path, 'documentsUpload')
                ? HttpFactory::response(self::changeLog('CHANGE', $resource, (int) ($segments[1] ?? 0)), 201)
                : HttpFactory::response(self::changeLog('CREATE', $resource, 1001), 201),
            'PUT' => HttpFactory::response(self::changeLog('CHANGE', $resource, (int) ($segments[1] ?? 0))),
            default => HttpFactory::response('', 200),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function changeLog(string $modification, string $resource, int $id): array
    {
        $objectClass = match ($resource) {
            'timeentries' => 'timeentry',
            'transactionentries' => 'transactionentry',
            'salesopportunities' => 'salesopportunity',
            default => rtrim($resource, 's'),
        };

        return ['changelog' => [[
            'deletedWith' => '',
            'modification' => $modification,
            'newValueIsDictionary' => false,
            'objectClass' => $objectClass,
            'objectId' => $id,
            'objectLabel' => 'Fake ' . $objectClass,
            'oldValueIsDictionary' => false,
            'property' => '',
        ]]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function customer(): array
    {
        return [
            'id' => 7001,
            'name' => 'Przykładowa Firma sp. z o.o.',
            'label' => 'Przykładowa Firma',
            'nipNumber' => '1060000062',
            'naturalPerson' => false,
            'customerType' => ['key' => 'CUSTOMER', 'label' => 'Klient'],
            'officeAddress' => ['street' => 'ul. Testowa 1', 'postCode' => '00-001', 'city' => 'Warszawa', 'country' => 'Polska'],
            'creationDate' => '2026-01-16T09:45:14Z',
            'lastUpdateDate' => '2026-03-05T10:10:16Z',
        ];
    }

    /**
     * Path below /svc/v1/ without the query string, for example "customers" or "transactions/50035".
     */
    private static function path(Request $request): string
    {
        $path = (string) parse_url($request->url(), PHP_URL_PATH);
        $position = strpos($path, self::API_SEGMENT);

        return $position === false ? '' : trim(substr($path, $position + strlen(self::API_SEGMENT)), '/');
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function body(Request $request): array
    {
        $decoded = json_decode($request->body(), true);

        return is_array($decoded) ? $decoded : [];
    }
}
