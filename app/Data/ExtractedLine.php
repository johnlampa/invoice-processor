<?php

namespace App\Data;

final readonly class ExtractedLine
{
    public function __construct(
        public ?string $sku,
        public string $description,
        public float $quantity,
        public int $unitPrice,
        public int $amount,
    ) {}
}
