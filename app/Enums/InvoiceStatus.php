<?php

namespace App\Enums;

enum InvoiceStatus: string
{
    case Received = 'received';
    case NeedsReview = 'needs_review';
    case Approved = 'approved';
    case Exported = 'exported';
    case Rejected = 'rejected';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function isPaymentCommitted(): bool
    {
        return in_array($this, [self::Approved, self::Exported], true);
    }
}
