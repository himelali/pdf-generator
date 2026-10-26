<?php

namespace Himelali\PdfGenerator\Exceptions;

use Throwable;

/**
 * Marker interface implemented by every exception thrown by this package.
 *
 * Catch this interface to handle any PDF generator failure in one place.
 */
interface PdfException extends Throwable
{
}
