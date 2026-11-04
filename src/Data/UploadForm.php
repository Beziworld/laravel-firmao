<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * Pre-signed upload form returned when an attachment is registered with POST {object}/{id}/documents/{fileName}.
 *
 * The file itself is then sent as multipart/form-data to "action" with
 * the "fields" (signature, policy, key, ...) followed by the file.
 */
final readonly class UploadForm
{
    /**
     * @param array<string, string> $fields
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public ?string $action,
        public string $method,
        public array $fields,
        public ?int $maxFileSize,
        public ChangeLog $changeLog,
        public array $raw = [],
    ) {}

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = Cast::map($data['formAttributes'] ?? null);
        $fields = [];

        foreach (Cast::map($data['formFields'] ?? null) as $name => $value) {
            $value = Cast::string($value);

            if ($value !== null) {
                $fields[$name] = $value;
            }
        }

        return new self(
            action: Cast::string($attributes['action'] ?? null),
            method: Cast::string($attributes['method'] ?? null) ?? 'POST',
            fields: $fields,
            maxFileSize: Cast::int($data['maxFileSize'] ?? null),
            changeLog: ChangeLog::fromArray($data),
            raw: $data,
        );
    }
}
