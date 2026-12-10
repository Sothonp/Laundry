<?php

namespace App\Models;

use App\Enums\Currency;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentMethod extends Model
{
    public const KHR_CASH = 'khr_cash';

    public const USD_CASH = 'usd_cash';

    public const ABA_KHQR = 'aba_khqr';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'requires_reference' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** Cash methods can have change handed back; digital ones (ABA) cannot. */
    public function isCash(): bool
    {
        return $this->register?->type === 'cash';
    }
}
