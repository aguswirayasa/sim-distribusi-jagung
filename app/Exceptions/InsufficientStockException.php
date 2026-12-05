<?php

namespace App\Exceptions;

/** R3: there is not enough available stock for the quantity asked for. */
class InsufficientStockException extends DomainRuleException
{
    public function __construct(
        public readonly string $requestedKg,
        public readonly string $availableKg,
    ) {
        parent::__construct(sprintf(
            'Stok tersedia tidak mencukupi: dibutuhkan %s, tersedia %s.',
            kg($requestedKg),
            kg($availableKg),
        ));
    }
}
