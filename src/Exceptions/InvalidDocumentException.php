<?php

namespace Himelali\PdfGenerator\Exceptions;

use InvalidArgumentException;

/**
 * Thrown when a document setting (paper, orientation, margins, ...) is invalid.
 */
class InvalidDocumentException extends InvalidArgumentException implements PdfException
{
}
