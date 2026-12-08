<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Facades;

use Beziworld\Firmao\FirmaoManager;
use Beziworld\Firmao\Testing\FirmaoFake;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * Facade of the Firmao connection manager; client calls go to the default connection.
 *
 * @method static \Beziworld\Firmao\FirmaoClient connection(?string $name = null)
 * @method static \Beziworld\Firmao\FirmaoClient using(\Beziworld\Firmao\FirmaoConfig|array<string, mixed> $config)
 * @method static string getDefaultConnection()
 * @method static list<string> connectionNames()
 * @method static void purge(?string $name = null)
 * @method static \Beziworld\Firmao\FirmaoConfig config()
 * @method static string|null connectionName()
 * @method static \Beziworld\Firmao\Api\CustomersApi customers()
 * @method static \Beziworld\Firmao\Api\ContactsApi contacts()
 * @method static \Beziworld\Firmao\Api\ResourceApi<\Beziworld\Firmao\Data\CustomerGroup> customerGroups()
 * @method static \Beziworld\Firmao\Api\ProductsApi products()
 * @method static \Beziworld\Firmao\Api\TransactionsApi transactions()
 * @method static \Beziworld\Firmao\Api\TransactionsApi invoices()
 * @method static \Beziworld\Firmao\Api\TransactionEntriesApi transactionEntries()
 * @method static \Beziworld\Firmao\Api\OffersApi offers()
 * @method static \Beziworld\Firmao\Api\AgreementsApi agreements()
 * @method static \Beziworld\Firmao\Api\StorageDocsApi storageDocs()
 * @method static \Beziworld\Firmao\Api\TasksApi tasks()
 * @method static \Beziworld\Firmao\Api\ResourceApi<\Beziworld\Firmao\Data\Project> projects()
 * @method static \Beziworld\Firmao\Api\ResourceApi<\Beziworld\Firmao\Data\SalesNote> salesNotes()
 * @method static \Beziworld\Firmao\Api\SalesOpportunitiesApi salesOpportunities()
 * @method static \Beziworld\Firmao\Api\TimeEntriesApi timeEntries()
 * @method static \Beziworld\Firmao\Api\DocumentsApi documents()
 * @method static \Beziworld\Firmao\Api\ResourceApi<\Beziworld\Firmao\Data\Mail> mails()
 * @method static \Beziworld\Firmao\Api\InvoiceNumbersApi invoiceNumbers()
 * @method static \Beziworld\Firmao\Api\ResourceApi<array<string, mixed>> resourceOf(string $path)
 * @method static \Beziworld\Firmao\Api\ResourceApi<covariant mixed> api(string $resource)
 * @method static \Beziworld\Firmao\Data\Page<array<string, mixed>> ping()
 * @method static array<array-key, mixed> request(string $method, string $path, \Beziworld\Firmao\Support\Query|array<array-key, mixed> $query = [], array<array-key, mixed>|null $body = null)
 * @method static \Illuminate\Http\Client\Response raw(string $method, string $path, \Beziworld\Firmao\Support\Query|array<array-key, mixed> $query = [], array<array-key, mixed>|null $body = null)
 * @method static array<array-key, mixed> get(string $path, \Beziworld\Firmao\Support\Query|array<array-key, mixed> $query = [])
 * @method static array<array-key, mixed> post(string $path, array<array-key, mixed> $body, \Beziworld\Firmao\Support\Query|array<array-key, mixed> $query = [])
 * @method static array<array-key, mixed> put(string $path, array<array-key, mixed> $body)
 * @method static array<array-key, mixed> delete(string $path)
 * @method static array<array-key, mixed> upload(string $path, string $contents, string $fileName, array<string, string> $fields = [])
 * @method static \Beziworld\Firmao\Data\Pdf pdf(string $path, \Beziworld\Firmao\Support\Query|array<array-key, mixed> $query, string $fileName)
 *
 * @see FirmaoManager
 * @see \Beziworld\Firmao\FirmaoClient
 */
final class Firmao extends Facade
{
    /**
     * Replaces Firmao HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by a path below /svc/v1/, see FirmaoFake::fake().
     */
    public static function fake(array $responses = []): FirmaoFake
    {
        /** @var array<string, array<array-key, mixed>|string|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertCreated(string $resource, ?Closure $callback = null): void
    {
        self::testDouble()->assertCreated($resource, $callback);
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertInvoiceCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertInvoiceCreated($callback);
    }

    /**
     * Requests sent to the Firmao REST API, optionally filtered by the callback.
     *
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return FirmaoManager::class;
    }

    private static function testDouble(): FirmaoFake
    {
        $app = static::getFacadeApplication();
        $config = $app?->make(Config::class)->get('firmao');

        return new FirmaoFake(
            $app?->make(HttpFactory::class) ?? new HttpFactory(),
            FirmaoFake::baseUrlsFrom(is_array($config) ? $config : []),
        );
    }
}
