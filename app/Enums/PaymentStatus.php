<?php

namespace App\Enums;

/**
 * Lifecycle of a single payment record.
 *
 * Phase 1 (manual) only ever creates Confirmed payments: staff verify that the
 * money arrived, then confirm. Pending and Failed are reserved for Phase 2
 * (automatic ABA PayWay callbacks) so that integration needs no schema change.
 */
enum PaymentStatus: string
{
    /** Reserved for Phase 2: payment requested, awaiting provider confirmation. */
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    /** Reserved for Phase 2: provider reported the payment failed. */
    case Failed = 'failed';
    /** Entered by mistake; treated as if it never happened (kept for audit). */
    case Voided = 'voided';
    /** Money was really received and later given back to the customer. */
    case Refunded = 'refunded';

    /**
     * Statuses whose money really arrived on the payment date. A refunded
     * payment still counts as received on its original date; the refund is a
     * separate outflow on the refund date, so historical reports stay accurate.
     *
     * @return list<string>
     */
    public static function receivedValues(): array
    {
        return [self::Confirmed->value, self::Refunded->value];
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Failed => 'Failed',
            self::Voided => 'Voided',
            self::Refunded => 'Refunded',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Confirmed => 'emerald',
            self::Refunded => 'amber',
            self::Voided, self::Failed => 'rose',
            self::Pending => 'slate',
        };
    }
}
