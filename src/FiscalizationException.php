<?php

declare(strict_types=1);

namespace SoloInvoice;

/**
 * The invoice was not confirmed as issued. The caller decides about a retry.
 */
final class FiscalizationException extends \RuntimeException
{
}
