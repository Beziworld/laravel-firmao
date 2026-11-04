<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Exceptions;

use Throwable;

/**
 * Raised when Firmao rejects a request, returns an unreadable response or cannot be reached.
 *
 * Firmao reports failures with a standard HTTP status and, in most cases, a
 * JSON body such as {"errorCode":"entityNotFoundForId","field":"project",
 * "rejectedValue":"50","additionalInfo":{"id":"50","cls":"project"}}. The
 * fields are exposed by errorCode(), field(), rejectedValue() and
 * additionalInfo(); the complete decoded body by body().
 */
class ApiException extends FirmaoException
{
    public const string ENTITY_NOT_FOUND = 'entityNotFoundForId';

    public const string DUPLICATE_VALUE = 'duplicateValueFoundException';

    public const string TRANSACTION_NUMBER_EXISTS = 'transactionNumberAlreadyExists';

    public const string STORAGE_DOC_MISMATCH = 'shouldSkipStorageDocAutocreation';

    public const string USER_NOT_FOUND = 'userNotFound';

    /**
     * @param array<array-key, mixed> $body
     */
    final public function __construct(
        string $message,
        private readonly string $operation,
        private readonly ?int $httpStatus = null,
        private readonly ?string $errorCode = null,
        private readonly array $body = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus ?? 0, $previous);
    }

    /**
     * Builds the exception from an error response.
     *
     * @param array<array-key, mixed> $body Decoded JSON body; empty when the body was not JSON.
     */
    public static function fromResponse(string $operation, int $status, array $body, string $rawBody = ''): static
    {
        $errorCode = is_string($body['errorCode'] ?? null) && $body['errorCode'] !== '' ? $body['errorCode'] : null;

        if ($errorCode !== null) {
            $field = $body['field'] ?? $body['fieldName'] ?? null;
            $details = [];

            if (is_scalar($field)) {
                $details[] = 'field ' . $field;
            }

            if (is_scalar($body['rejectedValue'] ?? null)) {
                $details[] = 'value ' . $body['rejectedValue'];
            }

            $message = sprintf('Firmao %s failed (HTTP %d): %s%s', $operation, $status, $errorCode, $details !== [] ? ' (' . implode(', ', $details) . ')' : '');
        } elseif ($status === 404 && str_contains(strtolower($rawBody), '<html')) {
            $message = sprintf('Firmao %s failed (HTTP 404): the organization identifier or the resource path is unknown.', $operation);
        } else {
            $message = sprintf('Firmao %s failed with HTTP status %d.', $operation, $status);
        }

        return new static($message, $operation, $status, $errorCode, $body);
    }

    public static function invalidResponse(string $operation, int $status, string $reason): static
    {
        return new static(sprintf('Firmao %s returned an unreadable response: %s', $operation, $reason), $operation, $status);
    }

    public static function transport(string $operation, Throwable $previous): static
    {
        return new static('Could not connect to Firmao: ' . $previous->getMessage(), $operation, previous: $previous);
    }

    /**
     * HTTP method and path of the failed call, for example "POST customers".
     */
    public function operation(): string
    {
        return $this->operation;
    }

    public function httpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * Firmao error code, for example "duplicateValueFoundException" or "transactionNumberAlreadyExists".
     */
    public function errorCode(): ?string
    {
        return $this->errorCode;
    }

    /**
     * Field the error refers to ("field" or, for duplicates, "fieldName").
     */
    public function field(): ?string
    {
        $field = $this->body['field'] ?? $this->body['fieldName'] ?? null;

        return is_scalar($field) ? (string) $field : null;
    }

    public function rejectedValue(): ?string
    {
        $value = $this->body['rejectedValue'] ?? null;

        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    public function additionalInfo(): array
    {
        $info = $this->body['additionalInfo'] ?? null;

        return is_array($info) ? $info : [];
    }

    /**
     * Complete decoded error body.
     *
     * @return array<array-key, mixed>
     */
    public function body(): array
    {
        return $this->body;
    }

    /**
     * Identifiers of the existing records reported with duplicateValueFoundException (HTTP 409).
     *
     * @return list<int>
     */
    public function duplicateIds(): array
    {
        $ids = [];
        $duplicates = $this->body['duplicateValues'] ?? null;

        foreach (is_array($duplicates) ? $duplicates : [] as $duplicate) {
            if (is_array($duplicate) && is_numeric($duplicate['objectId'] ?? null)) {
                $ids[] = (int) $duplicate['objectId'];
            }
        }

        return $ids;
    }

    /**
     * Next free document number proposed with transactionNumberAlreadyExists.
     */
    public function suggestedNumber(): ?string
    {
        $number = $this->additionalInfo()['suggestedNumber'] ?? null;

        return is_scalar($number) ? (string) $number : null;
    }

    public function isAuthenticationError(): bool
    {
        return $this->httpStatus === 401 || $this->errorCode === self::USER_NOT_FOUND;
    }

    public function isAuthorizationError(): bool
    {
        return $this->httpStatus === 403;
    }

    public function isNotFound(): bool
    {
        return $this->httpStatus === 404 || $this->errorCode === self::ENTITY_NOT_FOUND;
    }

    public function isDuplicate(): bool
    {
        return $this->errorCode === self::DUPLICATE_VALUE || $this->errorCode === self::TRANSACTION_NUMBER_EXISTS;
    }

    public function isConflict(): bool
    {
        return $this->httpStatus === 409;
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429;
    }

    public function isTransportError(): bool
    {
        return $this->getPrevious() !== null && $this->httpStatus === null;
    }

    /**
     * Whether repeating the same call later may succeed: transport errors, HTTP 429 and HTTP 5xx.
     */
    public function isRetryable(): bool
    {
        return $this->isTransportError()
            || $this->httpStatus === 429
            || ($this->httpStatus !== null && $this->httpStatus >= 500);
    }
}
