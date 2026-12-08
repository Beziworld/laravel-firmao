<?php

declare(strict_types=1);

namespace Beziworld\Firmao;

use Beziworld\Firmao\Api\AgreementsApi;
use Beziworld\Firmao\Api\ContactsApi;
use Beziworld\Firmao\Api\CustomersApi;
use Beziworld\Firmao\Api\DocumentsApi;
use Beziworld\Firmao\Api\InvoiceNumbersApi;
use Beziworld\Firmao\Api\OffersApi;
use Beziworld\Firmao\Api\ProductsApi;
use Beziworld\Firmao\Api\ResourceApi;
use Beziworld\Firmao\Api\SalesOpportunitiesApi;
use Beziworld\Firmao\Api\StorageDocsApi;
use Beziworld\Firmao\Api\TasksApi;
use Beziworld\Firmao\Api\TimeEntriesApi;
use Beziworld\Firmao\Api\TransactionEntriesApi;
use Beziworld\Firmao\Api\TransactionsApi;
use Beziworld\Firmao\Data\CustomerGroup;
use Beziworld\Firmao\Data\Mail;
use Beziworld\Firmao\Data\Page;
use Beziworld\Firmao\Data\Pdf;
use Beziworld\Firmao\Data\Project;
use Beziworld\Firmao\Data\SalesNote;
use Beziworld\Firmao\Exceptions\ApiException;
use Beziworld\Firmao\Exceptions\PdfNotAvailable;
use Beziworld\Firmao\Exceptions\RateLimitExceeded;
use Beziworld\Firmao\Support\HttpLogger;
use Beziworld\Firmao\Support\Query;
use Beziworld\Firmao\Support\RetryPolicy;
use Beziworld\Firmao\Support\Throttle;
use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Sleep;
use JsonException;
use Psr\Log\LoggerInterface;

/**
 * Client of the Firmao REST API (https://system.firmao.pl/{organization}/svc/v1) for one organization.
 *
 * Resource groups (customers(), products(), transactions(), ...) offer
 * typed reads and the documented writes; request() reaches any other
 * endpoint. Reads are retried on connection errors, HTTP 5xx and 429;
 * writes are sent once.
 */
final class FirmaoClient
{
    /** @var array<string, object> */
    private array $resources = [];

    private ?Throttle $throttle = null;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly FirmaoConfig $config,
        private readonly ?string $connectionName = null,
        ?RateLimiter $limiter = null,
        private readonly ?LoggerInterface $logger = null,
    ) {
        if ($limiter !== null && $config->throttlePerMinute !== null) {
            $key = 'firmao:throttle:' . sha1($config->baseUrl . '|' . $config->organization . '|' . $config->login);
            $this->throttle = new Throttle($limiter, $key, $config->throttlePerMinute);
        }
    }

    public function config(): FirmaoConfig
    {
        return $this->config;
    }

    /**
     * Name of the configured connection; null for clients created with using().
     */
    public function connectionName(): ?string
    {
        return $this->connectionName;
    }

    public function customers(): CustomersApi
    {
        return $this->resource(CustomersApi::class);
    }

    public function contacts(): ContactsApi
    {
        return $this->resource(ContactsApi::class);
    }

    /**
     * @return ResourceApi<CustomerGroup>
     */
    public function customerGroups(): ResourceApi
    {
        /** @var ResourceApi<CustomerGroup> */
        return $this->resources['customergroups'] ??= new ResourceApi($this, 'customergroups', fn(array $data): CustomerGroup => CustomerGroup::fromArray($data, $this->config->timezone));
    }

    public function products(): ProductsApi
    {
        return $this->resource(ProductsApi::class);
    }

    /**
     * Invoices, receipts, pro formas, corrections and purchase documents.
     */
    public function transactions(): TransactionsApi
    {
        return $this->resource(TransactionsApi::class);
    }

    /**
     * Alias of transactions().
     */
    public function invoices(): TransactionsApi
    {
        return $this->transactions();
    }

    public function transactionEntries(): TransactionEntriesApi
    {
        return $this->resource(TransactionEntriesApi::class);
    }

    /**
     * Offers and orders.
     */
    public function offers(): OffersApi
    {
        return $this->resource(OffersApi::class);
    }

    public function agreements(): AgreementsApi
    {
        return $this->resource(AgreementsApi::class);
    }

    public function storageDocs(): StorageDocsApi
    {
        return $this->resource(StorageDocsApi::class);
    }

    public function tasks(): TasksApi
    {
        return $this->resource(TasksApi::class);
    }

    /**
     * @return ResourceApi<Project>
     */
    public function projects(): ResourceApi
    {
        /** @var ResourceApi<Project> */
        return $this->resources['projects'] ??= new ResourceApi($this, 'projects', fn(array $data): Project => Project::fromArray($data, $this->config->timezone));
    }

    /**
     * @return ResourceApi<SalesNote>
     */
    public function salesNotes(): ResourceApi
    {
        /** @var ResourceApi<SalesNote> */
        return $this->resources['salesnotes'] ??= new ResourceApi($this, 'salesnotes', fn(array $data): SalesNote => SalesNote::fromArray($data, $this->config->timezone));
    }

    /**
     * Sales opportunities (deals).
     */
    public function salesOpportunities(): SalesOpportunitiesApi
    {
        return $this->resource(SalesOpportunitiesApi::class);
    }

    public function timeEntries(): TimeEntriesApi
    {
        return $this->resource(TimeEntriesApi::class);
    }

    /**
     * Files and attachments.
     */
    public function documents(): DocumentsApi
    {
        return $this->resource(DocumentsApi::class);
    }

    /**
     * @return ResourceApi<Mail>
     */
    public function mails(): ResourceApi
    {
        /** @var ResourceApi<Mail> */
        return $this->resources['mails'] ??= new ResourceApi($this, 'mails', fn(array $data): Mail => Mail::fromArray($data, $this->config->timezone));
    }

    /**
     * Document numbering series.
     */
    public function invoiceNumbers(): InvoiceNumbersApi
    {
        return $this->resource(InvoiceNumbersApi::class);
    }

    /**
     * Generic access to any resource by its path, with rows returned as arrays.
     *
     * @return ResourceApi<array<string, mixed>>
     */
    public function resourceOf(string $path): ResourceApi
    {
        /** @var ResourceApi<array<string, mixed>> */
        return $this->resources['generic:' . $path] ??= new ResourceApi($this, trim($path, '/'), static fn(array $data): array => $data);
    }

    /**
     * Resource group by its API path: the typed group for documented resources
     * ("customers", "products", "transactions", ...), a generic one returning arrays otherwise.
     *
     * @return ResourceApi<covariant mixed>
     */
    public function api(string $resource): ResourceApi
    {
        return match (strtolower(trim($resource, '/'))) {
            'customers' => $this->customers(),
            'contacts' => $this->contacts(),
            'customergroups' => $this->customerGroups(),
            'products' => $this->products(),
            'transactions' => $this->transactions(),
            'transactionentries' => $this->transactionEntries(),
            'offers' => $this->offers(),
            'agreements' => $this->agreements(),
            'storagedocs' => $this->storageDocs(),
            'tasks' => $this->tasks(),
            'projects' => $this->projects(),
            'salesnotes' => $this->salesNotes(),
            'salesopportunities' => $this->salesOpportunities(),
            'timeentries' => $this->timeEntries(),
            'documents' => $this->documents(),
            'mails' => $this->mails(),
            'invoicenumbers' => $this->invoiceNumbers(),
            default => $this->resourceOf($resource),
        };
    }

    /**
     * Verifies the organization and the credentials with the cheapest documented read (customers, limit 1).
     *
     * @return Page<array<string, mixed>>
     */
    public function ping(): Page
    {
        return $this->resourceOf('customers')->page(Query::make()->start(0)->limit(1));
    }

    /**
     * Sends any request and returns the decoded JSON body.
     *
     * Bodies are sent as JSON exactly as given (no key flattening). GET
     * requests are retried like every other read; other methods are sent once.
     *
     * @param Query|array<array-key, mixed> $query
     * @param array<array-key, mixed>|null $body
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $path, Query|array $query = [], ?array $body = null): array
    {
        $method = strtoupper($method);
        $response = $this->send($method, $path, Query::of($query)->toArray(), $body);

        return $this->decode($response, $method . ' ' . trim($path, '/'));
    }

    /**
     * Sends any request and returns the HTTP response without decoding it (errors still raise exceptions).
     *
     * @param Query|array<array-key, mixed> $query
     * @param array<array-key, mixed>|null $body
     */
    public function raw(string $method, string $path, Query|array $query = [], ?array $body = null): Response
    {
        return $this->send(strtoupper($method), $path, Query::of($query)->toArray(), $body);
    }

    /**
     * Reads a list endpoint (GET), adding the configured dataFormat.
     *
     * @param Query|array<array-key, mixed> $query
     * @return array<array-key, mixed>
     */
    public function get(string $path, Query|array $query = []): array
    {
        $query = Query::of($query);

        if ($this->config->dataFormat !== null && ! $query->hasParameter('dataFormat')) {
            $query->with('dataFormat', $this->config->dataFormat);
        }

        return $this->request('GET', $path, $query);
    }

    /**
     * @param array<array-key, mixed> $body
     * @param Query|array<array-key, mixed> $query
     * @return array<array-key, mixed>
     */
    public function post(string $path, array $body, Query|array $query = []): array
    {
        return $this->request('POST', $path, $query, $body);
    }

    /**
     * @param array<array-key, mixed> $body
     * @return array<array-key, mixed>
     */
    public function put(string $path, array $body): array
    {
        return $this->request('PUT', $path, [], $body);
    }

    /**
     * @return array<array-key, mixed>
     */
    public function delete(string $path): array
    {
        return $this->request('DELETE', $path);
    }

    /**
     * Uploads a file as multipart/form-data (field "file") to a path such as customers/51/documentsUpload.
     *
     * @param array<string, string> $fields
     * @return array<array-key, mixed>
     */
    public function upload(string $path, string $contents, string $fileName, array $fields = []): array
    {
        $response = $this->send('POST', $path, [], null, [$contents, $fileName, $fields]);

        return $this->decode($response, 'POST ' . trim($path, '/'));
    }

    /**
     * Downloads a report rendered from a print template as PDF.
     *
     * @param Query|array<array-key, mixed> $query
     *
     * @throws PdfNotAvailable When the response is not a PDF document.
     */
    public function pdf(string $path, Query|array $query, string $fileName): Pdf
    {
        $path = trim($path, '/');
        $response = $this->send('GET', $path, Query::of($query)->toArray(), null, null, 'application/pdf, */*');
        $body = $response->body();
        $type = $response->header('Content-Type');

        if (! str_starts_with($body, '%PDF')) {
            throw PdfNotAvailable::for($path, $type !== '' ? $type : 'unknown');
        }

        return new Pdf($body, $fileName, 'application/pdf');
    }

    /**
     * Pages of a list endpoint mapped with the given function.
     *
     * @template TItem
     *
     * @param Closure(array<string, mixed>): TItem $map
     * @return Page<TItem>
     */
    public function page(string $path, Query $query, Closure $map): Page
    {
        $response = $this->get($path, $query);

        return Page::fromResponse($response, $query->getStart(), $query->getLimit(), $map);
    }

    /**
     * Lazily walks every page of a list endpoint ("start" and "limit"), fetching the next page only when needed.
     *
     * @template TItem
     *
     * @param Closure(array<string, mixed>): TItem $map
     * @return LazyCollection<int, TItem>
     */
    public function lazy(string $path, Query $query, Closure $map, ?int $pageSize = null): LazyCollection
    {
        $pageSize ??= $query->getLimit() ?? $this->config->pageSize;
        $start = $query->getStart();

        return LazyCollection::make(function () use ($path, $query, $map, $pageSize, $start): \Generator {
            $guard = 0;

            do {
                $page = $this->page($path, (clone $query)->start($start)->limit($pageSize), $map);

                foreach ($page->items as $item) {
                    yield $item;
                }

                $start = $page->nextStart();
            } while ($page->hasMore() && ++$guard < 100_000);
        });
    }

    /**
     * @template TResource of object
     *
     * @param class-string<TResource> $class
     * @return TResource
     */
    private function resource(string $class): object
    {
        $resource = $this->resources[$class] ??= new $class($this);

        /** @var TResource $resource */
        return $resource;
    }

    /**
     * @param array<string, string> $query
     * @param array<array-key, mixed>|null $body
     * @param array{string, string, array<string, string>}|null $file
     */
    private function send(string $method, string $path, array $query, ?array $body, ?array $file = null, string $accept = 'application/json'): Response
    {
        $path = trim($path, '/');
        $operation = $method . ' ' . $path;
        $url = $this->config->apiUrl() . '/' . $path . ($query !== [] ? '?' . Query::build($query) : '');
        // Only reads are safe to repeat: Firmao documents no idempotency key, so a repeated
        // POST, PUT or DELETE could create a second record or apply a change twice.
        $policy = $method === 'GET' ? $this->config->retryPolicy() : new RetryPolicy(1);
        $encoded = null;

        if ($body !== null) {
            try {
                $encoded = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            } catch (JsonException $exception) {
                throw new ApiException('The request body could not be encoded as JSON: ' . $exception->getMessage(), $operation, previous: $exception);
            }
        }

        for ($attempt = 1; ; $attempt++) {
            $this->throttle?->wait();

            try {
                $request = $this->pending()->withHeaders(['Accept' => $accept]);

                if ($file !== null) {
                    $response = $request->asMultipart()->attach('file', $file[0], $file[1])->post($url, $file[2]);
                } else {
                    if ($encoded !== null) {
                        $request = $request->withBody($encoded, 'application/json; charset=UTF-8');
                    }

                    $response = $request->send($method, $url);
                }
            } catch (ConnectionException $exception) {
                if ($policy->shouldRetry($attempt, null)) {
                    $this->pause($policy->delay($attempt));

                    continue;
                }

                throw ApiException::transport($operation, $exception);
            }

            $status = $response->status();

            if ($status < 400) {
                return $response;
            }

            $retryAfter = is_numeric($response->header('Retry-After')) ? (int) $response->header('Retry-After') : null;

            if ($policy->shouldRetry($attempt, $status)) {
                $this->pause($policy->delay($attempt, $retryAfter));

                continue;
            }

            $decoded = $this->tryDecode($response->body());

            if ($status === 429) {
                throw RateLimitExceeded::create($operation, $retryAfter, $decoded);
            }

            throw ApiException::fromResponse($operation, $status, $decoded, $response->body());
        }
    }

    private function pending(): PendingRequest
    {
        $request = $this->http->createPendingRequest()
            ->withBasicAuth($this->config->login, $this->config->password)
            ->timeout($this->config->timeout)
            ->connectTimeout($this->config->connectTimeout);

        if ($this->logger !== null) {
            $request->withMiddleware(HttpLogger::middleware($this->logger, 'Firmao'));
        }

        return $request;
    }

    private function pause(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            Sleep::for($milliseconds)->milliseconds();
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function decode(Response $response, string $operation): array
    {
        $body = trim($response->body());

        if ($body === '') {
            return [];
        }

        try {
            $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw ApiException::invalidResponse($operation, $response->status(), $exception->getMessage());
        }

        return is_array($decoded) ? $decoded : ['value' => $decoded];
    }

    /**
     * @return array<array-key, mixed>
     */
    private function tryDecode(string $body): array
    {
        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
