<?php

namespace App\Enums;

/**
 * Every reason an invoice can be held back. Blocking issues must be fixed; the rest can be accepted by a person.
 */
enum Issue: string
{
    case Unreadable = 'unreadable';
    case MissingField = 'missing_field';
    case TotalsMismatch = 'totals_mismatch';
    case InvalidDate = 'invalid_date';
    case UnverifiedField = 'unverified_field';
    case UnknownVendor = 'unknown_vendor';
    case BankDetailsChanged = 'bank_details_changed';
    case DuplicateInvoice = 'duplicate_invoice';
    case PossibleDuplicate = 'possible_duplicate';
    case UnknownPo = 'unknown_po';
    case PoVendorMismatch = 'po_vendor_mismatch';
    case CurrencyMismatch = 'currency_mismatch';
    case LineNotOnPo = 'line_not_on_po';
    case PriceAbovePo = 'price_above_po';
    case QuantityNotReceived = 'quantity_not_received';
    case OverAutoApprovalLimit = 'over_auto_approval_limit';

    public function isBlocking(): bool
    {
        return in_array($this, [
            self::Unreadable,
            self::MissingField,
            self::TotalsMismatch,
            self::InvalidDate,
            self::UnknownVendor,
            self::BankDetailsChanged,
            self::DuplicateInvoice,
            self::PoVendorMismatch,
            self::CurrencyMismatch,
        ], true);
    }

    public function label(): string
    {
        return ucfirst(str_replace(['_', ' po'], [' ', ' PO'], $this->value));
    }
}
