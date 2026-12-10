<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\SettlementStatus;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'transacted_at' => 'datetime',
            'transaction_date' => DateOnly::class,
            'cancelled_at' => 'datetime',
            'subtotal_khr' => 'decimal:2',
            'additional_charge_khr' => 'decimal:2',
            'discount_khr' => 'decimal:2',
            'total_khr' => 'decimal:2',
            'paid_khr' => 'decimal:2',
            'payment_status' => SettlementStatus::class,
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TransactionItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function canceller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** What the customer still owes (KHR). Zero for cancelled orders. */
    public function balanceKhr(): string
    {
        if ($this->isCancelled()) {
            return '0.00';
        }

        return Money::max('0', Money::sub($this->total_khr, $this->paid_khr));
    }

    /**
     * Re-derive paid_khr and payment_status from the payment rows. Only Confirmed payments count:
     * voided, refunded, pending and failed ones do not. Always call inside the caller's DB transaction.
     */
    public function recalculate(): void
    {
        $paid = (string) ($this->payments()->applied()->selectRaw('COALESCE(SUM(credited_khr), 0) AS s')->value('s') ?? '0');

        $status = match (true) {
            Money::gte($paid, $this->total_khr) => SettlementStatus::Paid,
            Money::gt($paid, '0') => SettlementStatus::Partial,
            default => SettlementStatus::Unpaid,
        };

        $this->forceFill([
            'paid_khr' => bcadd($paid, '0', 2),
            'payment_status' => $status->value,
        ])->save();
    }

    // Day / month / year of the order, derived from the system-generated date.
    public function getDayAttribute(): int
    {
        return (int) $this->transaction_date->format('j');
    }

    public function getMonthAttribute(): int
    {
        return (int) $this->transaction_date->format('n');
    }

    public function getYearAttribute(): int
    {
        return (int) $this->transaction_date->format('Y');
    }
}
