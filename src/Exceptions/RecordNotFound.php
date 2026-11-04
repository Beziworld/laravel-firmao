<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Exceptions;

/**
 * Raised by findOrFail() when no record of the resource has the given id.
 */
final class RecordNotFound extends FirmaoException
{
    public static function for(string $resource, int|string $id): self
    {
        return new self(sprintf('Firmao %s record "%s" was not found.', $resource, $id));
    }
}
