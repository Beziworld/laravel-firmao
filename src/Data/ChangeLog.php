<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Data;

use Beziworld\Firmao\Support\Cast;

/**
 * Response of a create (HTTP 201) or update (HTTP 200) call: the list of changes Firmao applied.
 *
 * Firmao does not return the saved object; the identifier of a created
 * record is the objectId of the CREATE entry, or the newValueId of the
 * ATTACH entry for objects attached to another one (time entries,
 * document lines).
 */
final readonly class ChangeLog
{
    /**
     * @param list<ChangeLogEntry> $entries
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public array $entries,
        public array $raw = [],
    ) {}

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $entries = array_map(ChangeLogEntry::fromArray(...), Cast::rows($data['changelog'] ?? null));

        /** @var array<string, mixed> $data */
        return new self($entries, $data);
    }

    /**
     * Identifier of the created record: the CREATE entry of the given class (or the first one), else the first attached value.
     */
    public function createdId(?string $objectClass = null): ?int
    {
        foreach ($this->entries as $entry) {
            if ($entry->modification === 'CREATE' && $entry->objectId !== null && ($objectClass === null || $entry->objectClass === $objectClass)) {
                return $entry->objectId;
            }
        }

        foreach ($this->entries as $entry) {
            if ($entry->modification === 'ATTACH' && $entry->newValueId !== null && ($objectClass === null || $entry->newValueClass === $objectClass)) {
                return $entry->newValueId;
            }
        }

        return null;
    }

    /**
     * Entries describing a change of the given property.
     *
     * @return list<ChangeLogEntry>
     */
    public function changesOf(string $property): array
    {
        return array_values(array_filter($this->entries, static fn(ChangeLogEntry $entry): bool => $entry->property === $property));
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }
}
