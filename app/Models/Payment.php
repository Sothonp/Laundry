<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\Currency;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'exchange_rate' => 'decimal:4',
            'amount_khr' => 'decimal:2',
            'change_khr' => 'decimal:2',
            'credited_khr' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'paid_at' => 'datetime',
            'paid_date' => DateOnly::class,
            'voided_at' => 'datetime',
            'refunded_at' => 'datetime',
            'refunded_date' => DateOnly::class,
        ];
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class, 'payment_method_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /** Payments whose money really arrived (confirmed, or confirmed-then-refunded). */
    public function scopeReceived(Builder $query): Builder
    {
        return $query->whereIn('status', PaymentStatus::receivedValues());
    }

    /** Payments that currently count towards what the order has been paid (not refunded / voided). */
    public function scopeApplied(Builder $query): Builder
    {
        return $query->where('status', PaymentStatus::Confirmed->value);
    }

    public function isConfirmed(): bool
    {
        return $this->status === PaymentStatus::Confirmed;
    }
}
