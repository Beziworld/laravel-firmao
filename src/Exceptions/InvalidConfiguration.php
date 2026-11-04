<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Exceptions;

/**
 * Raised when the package configuration is incomplete or invalid.
 */
final class InvalidConfiguration extends FirmaoException
{
    public static function missing(string $key, string $env): self
    {
        return new self(sprintf('Firmao "%s" is not configured. Set %s in the environment.', $key, $env));
    }

    public static function unknownConnection(string $name): self
    {
        return new self(sprintf('Firmao connection "%s" is not defined in config/firmao.php (connections).', $name));
    }

    public static function invalid(string $key, string $value): self
    {
        return new self(sprintf('Firmao "%s" has an invalid value "%s".', $key, $value));
    }
}
