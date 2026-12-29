<?php

declare(strict_types=1);

namespace SoloInvoice;

/**
 * Identifiers of one fiscalized invoice.
 *
 * JIR is issued by the Croatian Tax Administration. Without it the invoice is
 * not valid, so an instance cannot exist without one.
 */
final readonly class FiscalInvoice
{
    public function __construct(
        public string $jir,
        public string $zki,
        public ?string $pdfUrl = null,
    ) {
        if (trim($jir) === '') {
            throw new \InvalidArgumentException('Fiscal invoice requires a non-empty JIR.');
        }
    }
}
