<?php

declare(strict_types=1);

namespace Beziworld\Firmao\Exceptions;

/**
 * Raised when a report (PDF) request returns something other than a PDF document.
 */
final class PdfNotAvailable extends FirmaoException
{
    public static function for(string $path, string $contentType): self
    {
        return new self(sprintf('Firmao did not return a PDF for "%s" (content type "%s"). Check the document id and the template name.', $path, $contentType));
    }
}
