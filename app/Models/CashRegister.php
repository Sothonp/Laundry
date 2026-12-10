<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Enums\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One of the three separate money accounts: KHR cash, USD cash, ABA (KHR). */
class CashRegister extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'currency' => Currency::class,
            'initial_balance' => 'decimal:2',
            'initial_date' => DateOnly::class,
        ];
    }

    public function paymentMethods(): HasMany
    {
        return $this->hasMany(PaymentMethod::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CashRegisterMovement::class);
    }

    public function reconciliations(): HasMany
    {
        return $this->hasMany(CashRegisterReconciliation::class);
    }

    public function isCash(): bool
    {
        return $this->type === 'cash';
    }
}
