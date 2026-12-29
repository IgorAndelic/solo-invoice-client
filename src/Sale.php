<?php

declare(strict_types=1);

namespace SoloInvoice;

/**
 * One paid sale to be invoiced. The amount is in cents to avoid float rounding.
 */
final readonly class Sale
{
    public function __construct(
        public string $reference,
        public string $description,
        public int $amountCents,
    ) {
        if ($amountCents <= 0) {
            throw new \InvalidArgumentException('Sale amount must be positive.');
        }
    }
}
