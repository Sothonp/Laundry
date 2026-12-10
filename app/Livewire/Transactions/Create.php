<?php

namespace App\Livewire\Transactions;

use App\Livewire\Concerns\HandlesServiceErrors;
use App\Models\PaymentMethod;
use App\Models\Service;
use App\Models\Transaction;
use App\Services\ExchangeRateService;
use App\Services\PaymentService;
use App\Services\TransactionService;
use App\Support\Money;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * New Transaction screen (also used by admins to correct an existing order).
 *
 * Flow: tap a service -> set quantity -> choose how the customer paid -> enter the amount ->
 * Confirm payment -> Save. Nothing is marked paid until an amount is entered AND confirmed.
 */
#[Title('New Transaction')]
class Create extends Component
{
    use HandlesServiceErrors;

    /** Set when an admin is editing an existing order. */
    public ?Transaction $transaction = null;

    public string $customerName = '';

    public string $customerPhone = '';

    public string $notes = '';

    /** @var array<int, array{service_id: int, quantity: string}> */
    public array $lines = [];

    public string $additionalCharge = '';

    /** Discount as a percentage of the order (0-100, up to 2 decimals). Stored as whole riel. */
    public string $discountPercent = '';

    /** When editing: the discount already saved, kept exactly unless the percentage is changed. */
    #[Locked]
    public string $loadedDiscount = '';

    #[Locked]
    public string $loadedPercent = '';

    public string $payMethod = PaymentMethod::KHR_CASH;

    public string $payAmount = '';

    public string $payChange = '';

    public string $payReference = '';

    /** @var array<int, array<string, string>> payments confirmed on screen, written when the order is saved */
    public array $payments = [];

    public bool $saved = false;

    /** Service picker step 1: '' (nothing chosen yet), 'wash', 'dry' or 'wash_dry'. */
    public string $serviceType = '';

    /** Service picker step 2 (washing only): machine size in kg, e.g. '15' or '20'. */
    public string $washSize = '';

    /** Drying time typed by the cashier, in minutes. Charged per started 5-minute cycle. */
    public string $dryMinutes = '';

    /** One dryer unit = this many minutes (the dryer price is per cycle, e.g. 1,000 ៛ per 5 minutes). */
    public const DRY_CYCLE_MINUTES = 5;

    /** Longest drying time accepted on one order, in minutes. */
    public const DRY_MAX_MINUTES = 600;

    /** Language of this page only: 'en' or 'km'. Remembered for the session; no other page changes. */
    public string $lang = 'en';

    public const LANG_SESSION_KEY = 'new_transaction_lang';

    /** Water temperatures in the order the buttons show them. */
    public const TEMPERATURES = ['cold' => 'Cold water', 'warm' => 'Warm water', 'hot' => 'Hot water'];

    public function mount(?Transaction $transaction = null): void
    {
        $this->lang = session(self::LANG_SESSION_KEY) === 'km' ? 'km' : 'en';

        if ($transaction?->exists) {
            $this->authorize('update', $transaction);
            $transaction->load(['items', 'customer']);
            $this->transaction = $transaction;
            $this->customerName = (string) $transaction->customer?->name;
            $this->customerPhone = (string) $transaction->customer?->phone;
            $this->notes = (string) $transaction->notes;
            $this->additionalCharge = $this->plain($transaction->additional_charge_khr);
            if (Money::gt($transaction->discount_khr, '0')) {
                $gross = Money::add($transaction->total_khr, $transaction->discount_khr);
                $this->loadedDiscount = Money::norm($transaction->discount_khr);
                $this->loadedPercent = Money::isZero($gross) ? '100'
                    : $this->plain(Money::div(Money::mul($transaction->discount_khr, '100', 6), $gross, 2), 2);
                $this->discountPercent = $this->loadedPercent;
            }
            $this->lines = $transaction->items->map(fn ($i) => [
                'service_id' => (int) $i->service_id,
                'quantity' => $this->plain($i->quantity, 2),
            ])->all();
            $this->syncDryMinutes();
        } else {
            $this->authorize('create', Transaction::class);
        }
    }

    // ------------------------------------------------------------- language

    /** English / Khmer toggle for this page. */
    public function setLang(string $lang): void
    {
        $this->lang = $lang === 'km' ? 'km' : 'en';
        session([self::LANG_SESSION_KEY => $this->lang]);
    }

    /**
     * Text for this page in the chosen language. Khmer comes from lang/km.json, keyed by the
     * English text; anything without a Khmer entry stays in English. The app locale is not
     * touched, so the rest of the app is unaffected.
     */
    public function t(string $english, array $replace = []): string
    {
        return __($english, $replace, $this->lang === 'km' ? 'km' : 'en');
    }

    /** Service name in the chosen language: the Khmer name set by an admin, else lang/km.json. */
    public function serviceName(?Service $service): string
    {
        if (! $service) {
            return $this->t('Service');
        }
        if ($this->lang === 'km' && filled($service->name_km)) {
            return $service->name_km;
        }

        return $this->t($service->name);
    }

    // ------------------------------------------------------- service picker

    /** Step 1: Wash | Dry | Wash + Dry. */
    public function chooseType(string $type): void
    {
        if (! in_array($type, ['wash', 'dry', 'wash_dry'], true)) {
            return;
        }
        $this->serviceType = $type;
        $this->washSize = '';
        $this->resetErrorBag('dryMinutes');
        $this->syncDryMinutes(); // forget minutes typed earlier but never confirmed
    }

    /** Step 2 (washing): 15 kg or 20 kg machine. */
    public function chooseSize(string $size): void
    {
        if (array_key_exists($size, $this->serviceMenu['wash'])) {
            $this->washSize = $size;
        }
    }

    /** Go back one step in the picker. */
    public function pickerBack(): void
    {
        if ($this->washSize !== '') {
            $this->washSize = '';
        } else {
            $this->serviceType = '';
        }
    }

    /**
     * Step 3 (washing): a water temperature was tapped. Adds one load, then the picker goes back
     * to Wash | Dry | Wash + Dry. For "Wash + Dry" the drying minutes must be entered first.
     */
    public function chooseWash(int $serviceId): void
    {
        $size = $this->serviceMenu['wash'][$this->washSize] ?? [];
        if (! collect($size)->contains(fn ($s) => $s->id === $serviceId)) {
            return;
        }

        if ($this->serviceType === 'wash_dry' && $this->defaultDryer() && ! $this->applyDryMinutes()) {
            return;
        }

        $this->addService($serviceId);

        // Done: back to the start (Wash | Dry | Wash + Dry) for the next item.
        $this->serviceType = '';
        $this->washSize = '';
    }

    /** Dry: "Confirm" puts the minutes typed on the order, then the picker goes back to the start. */
    public function confirmDry(): void
    {
        if ($this->serviceType !== 'dry' || ! $this->applyDryMinutes()) {
            return;
        }

        $this->serviceType = '';
        $this->washSize = '';
    }

    /**
     * Put the minutes in the box on the order as the dryer line (whole 5-minute cycles).
     * Nothing changes while the cashier is typing; this runs on Confirm (Dry) or on the
     * water-temperature tap (Wash + Dry). Returns false, with an error shown, if the minutes are missing or wrong.
     */
    private function applyDryMinutes(): bool
    {
        $this->resetErrorBag('dryMinutes');
        $dryer = $this->defaultDryer();
        if (! $dryer) {
            return false;
        }

        $minutes = trim($this->dryMinutes);
        if ($minutes === '' || $minutes === '0') {
            $this->addError('dryMinutes', $this->t('Enter how many minutes to dry first.'));

            return false;
        }
        if (! ctype_digit($minutes) || (int) $minutes > self::DRY_MAX_MINUTES) {
            $this->addError('dryMinutes', $this->t('Enter whole minutes, from 1 to :max.', ['max' => self::DRY_MAX_MINUTES]));

            return false;
        }

        $cycles = (string) self::dryCycles((int) $minutes);
        $index = $this->dryerLineIndex();
        if ($index === null) {
            $this->lines[] = ['service_id' => $dryer->id, 'quantity' => $cycles];
        } else {
            $this->lines[$index]['quantity'] = $cycles;
        }
        $this->syncDryMinutes();
        $this->refreshComputed();

        return true;
    }

    /** 5-minute cycles needed for the minutes typed; a started cycle counts in full (7 min = 2 cycles). */
    public static function dryCycles(int $minutes): int
    {
        return intdiv($minutes + self::DRY_CYCLE_MINUTES - 1, self::DRY_CYCLE_MINUTES);
    }

    /** The dryer priced by minutes: the 5-minute dryer from the price list, else the first dryer. */
    public function defaultDryer(): ?Service
    {
        return $this->serviceMenu['dry']->first();
    }

    /** Position of the minutes-based dryer in $lines, or null when it is not on the order. */
    public function dryerLineIndex(): ?int
    {
        $dryer = $this->defaultDryer();
        if (! $dryer) {
            return null;
        }
        foreach ($this->lines as $i => $line) {
            if ((int) $line['service_id'] === $dryer->id) {
                return $i;
            }
        }

        return null;
    }

    /** Keep the minutes box in step after the dryer line changes by +/-, remove or a tap. */
    private function syncDryMinutes(): void
    {
        $index = $this->dryerLineIndex();
        $quantity = $index === null ? null : $this->lines[$index]['quantity'];
        $this->dryMinutes = ($quantity !== null && Money::isNumeric($quantity))
            ? (string) (int) round((float) $quantity * self::DRY_CYCLE_MINUTES)
            : '';
    }

    // ---------------------------------------------------------------- lines

    public function addService(int $serviceId): void
    {
        foreach ($this->lines as $i => $line) {
            if ($line['service_id'] === $serviceId) {
                $this->lines[$i]['quantity'] = $this->plain(Money::add($line['quantity'], 1), 2);
                $this->syncDryMinutes();
                $this->refreshComputed();

                return;
            }
        }

        if ($this->services->contains('id', $serviceId)) {
            $this->lines[] = ['service_id' => $serviceId, 'quantity' => '1'];
        }
        $this->syncDryMinutes();
        $this->refreshComputed();
    }

    public function increment(int $index): void
    {
        if (isset($this->lines[$index])) {
            $this->lines[$index]['quantity'] = $this->plain(Money::add($this->lines[$index]['quantity'], 1), 2);
            $this->syncDryMinutes();
            $this->refreshComputed();
        }
    }

    public function decrement(int $index): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }
        $next = Money::sub($this->lines[$index]['quantity'], 1);
        if (Money::gt($next, '0')) {
            $this->lines[$index]['quantity'] = $this->plain($next, 2);
        } else {
            $this->removeLine($index);
        }
        $this->syncDryMinutes();
        $this->refreshComputed();
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        $this->syncDryMinutes();
        $this->refreshComputed();
    }

    // ------------------------------------------------------------- payments

    public function selectMethod(string $code): void
    {
        $this->payMethod = $code;
        $this->payChange = '';
        $this->resetErrorBag(['payMethod', 'payAmount', 'payChange', 'payReference']);
        $this->refreshComputed();
    }

    /** Fill the amount with exactly what is still owed (riel methods only). */
    public function fillBalance(): void
    {
        if ($this->activeMethod()?->currency->value === 'KHR') {
            $this->payAmount = $this->plain($this->balance);
            $this->payChange = '';
            $this->refreshComputed();
        }
    }

    /**
     * "Confirm payment received": the cashier has checked the money really arrived.
     * On a new order this also saves the transaction straight away (there is no separate
     * Save button). If something is still owed, the rest is collected on the order page.
     */
    public function addPayment(PaymentService $service): void
    {
        if ($this->saved) {
            return;
        }
        $this->resetErrorBag(['payMethod', 'payAmount', 'payChange', 'payReference']);

        // A fully discounted order has nothing to collect: confirming just saves it.
        if (! $this->transaction && count($this->lines) > 0 && Money::isZero($this->total) && $this->percentIsValid()) {
            $this->save(app(TransactionService::class));

            return;
        }

        $method = $this->activeMethod();
        if (! $method) {
            $this->addError('payMethod', $this->t('Choose how the customer paid.'));

            return;
        }
        if (Money::isZero($this->total)) {
            $this->addError('payAmount', $this->t('Add a service first.'));

            return;
        }
        if (Money::isZero($this->balance)) {
            $this->addError('payAmount', $this->t('The order is already fully paid.'));

            return;
        }

        $reference = trim($this->payReference) !== '' ? trim($this->payReference) : null;

        try {
            $quote = $service->quote($method, $this->payAmount, $this->balance, trim($this->payChange) === '' ? null : $this->payChange);
            $service->assertReferenceFree($method, $reference);

            foreach ($this->payments as $p) {
                if ($reference !== null && $p['method'] === $method->code && $p['reference'] === $reference) {
                    throw ValidationException::withMessages(['reference' => $this->t("Reference ':ref' is already on this order.", ['ref' => $reference])]);
                }
            }
        } catch (ValidationException $e) {
            $this->failWith($e, ['amount' => 'payAmount', 'change' => 'payChange', 'reference' => 'payReference', 'method' => 'payMethod']);

            return;
        }

        $this->payments[] = [
            'method' => $method->code,
            'name' => $method->name,
            'currency' => $method->currency->value,
            'amount' => $quote['amount'],
            'change' => $quote['change_khr'],
            'credited' => $quote['credited_khr'],
            'reference' => (string) $reference,
        ];

        $this->payAmount = '';
        $this->payChange = '';
        $this->payReference = '';
        $this->refreshComputed();

        if (! $this->transaction) {
            $this->save(app(TransactionService::class));

            // Not saved (e.g. a customer detail needs fixing): take the payment back off the
            // screen so confirming again after the fix does not count it twice.
            if (! $this->saved) {
                array_pop($this->payments);
                $this->payAmount = $this->plain($quote['amount'], 2);
                $this->payReference = (string) $reference;
                $this->refreshComputed();
            }
        }
    }

    public function removePayment(int $index): void
    {
        unset($this->payments[$index]);
        $this->payments = array_values($this->payments);
        $this->refreshComputed();
    }

    // ----------------------------------------------------------------- save

    public function save(TransactionService $service): void
    {
        if ($this->saved) {
            return;
        }
        $this->resetErrorBag();

        if (! $this->percentIsValid()) {
            $this->addError('discountPercent', $this->t('Enter a discount from 0 to 100 %, e.g. 10 or 12.5.'));

            return;
        }

        if (trim($this->payAmount) !== '') {
            $this->addError('payAmount', $this->t('You typed a payment amount but did not confirm it. Press "Confirm payment received" or clear the amount.'));

            return;
        }

        $data = [
            'customer_name' => $this->customerName,
            'customer_phone' => $this->customerPhone,
            'notes' => $this->notes,
            'items' => $this->lines,
            'additional_charge' => $this->additionalCharge,
            'discount' => $this->totals['discount'],
        ];

        try {
            if ($this->transaction) {
                $this->authorize('update', $this->transaction);
                $saved = $service->update($this->transaction, $data, auth()->user());
                $message = "Transaction {$saved->code} updated.";
            } else {
                $this->authorize('create', Transaction::class);
                $data['payments'] = array_map(fn ($p) => [
                    'method' => $p['method'],
                    'amount' => $p['amount'],
                    'change' => $p['change'],
                    'reference' => $p['reference'] !== '' ? $p['reference'] : null,
                ], $this->payments);

                $saved = $service->create($data, auth()->user());
                $message = "Transaction {$saved->code} saved.";
            }
        } catch (ValidationException $e) {
            $this->failWith($e, ['additional_charge' => 'additionalCharge', 'discount' => 'discountPercent']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->saved = true;
        session()->flash('success', $message);
        $this->redirectRoute('transactions.show', ['transaction' => $saved->code]);
    }

    // ------------------------------------------------------------- computed

    /** @return Collection<int, Service> */
    #[Computed]
    public function services(): Collection
    {
        $keep = collect($this->lines)->pluck('service_id')->all();

        return Service::ordered()->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keep))->get();
    }

    /**
     * Active services sorted for the picker, using their codes from the price list:
     *  - wash:  wash_{kg}_{cold|warm|hot}, grouped as [kg => [temperature => Service]]
     *  - dry:   codes starting with "dry"
     *  - other: anything else an admin has added, shown as plain buttons so nothing is hidden.
     *
     * @return array{wash: array<string, array<string, Service>>, dry: Collection<int, Service>, other: Collection<int, Service>}
     */
    #[Computed]
    public function serviceMenu(): array
    {
        $wash = [];
        $dry = collect();
        $other = collect();
        $temps = array_keys(self::TEMPERATURES);

        foreach ($this->services->where('is_active', true) as $service) {
            if (preg_match('/^wash_(\d+)_('.implode('|', $temps).')$/', (string) $service->code, $m)) {
                $wash[$m[1]][$m[2]] = $service;
            } elseif (str_starts_with((string) $service->code, 'dry')) {
                $dry->push($service);
            } else {
                $other->push($service);
            }
        }

        // Only one dryer is priced by minutes (the 5-minute one); any other dryer an admin added
        // stays reachable as a plain button under "Other services".
        $default = $dry->firstWhere('code', 'dry_5min') ?? $dry->first();
        $other = $other->merge($dry->reject(fn ($s) => $s->id === $default?->id))->values();
        $dry = $default ? collect([$default]) : collect();

        ksort($wash, SORT_NUMERIC);
        foreach ($wash as $kg => $byTemp) {
            $wash[$kg] = array_replace(array_intersect_key(array_flip($temps), $byTemp), $byTemp);
        }

        return ['wash' => $wash, 'dry' => $dry, 'other' => $other];
    }

    /** @return Collection<int, PaymentMethod> */
    #[Computed]
    public function methods(): Collection
    {
        return PaymentMethod::active()->with('register')->orderBy('sort_order')->get();
    }

    /** @return array{subtotal: string, additional: string, discount: string, total: string} */
    #[Computed]
    public function totals(): array
    {
        $prices = $this->services->pluck('price_khr', 'id');
        $subtotal = '0.00';

        foreach ($this->lines as $line) {
            if (! Money::isNumeric($line['quantity']) || ! $prices->has($line['service_id'])) {
                continue;
            }
            // When editing, an existing line keeps the price it was sold at.
            $unit = $this->transaction?->items->firstWhere('service_id', $line['service_id'])?->unit_price_khr ?? $prices[$line['service_id']];
            $subtotal = Money::add($subtotal, Money::round(Money::mul($line['quantity'], $unit, 4), 0));
        }

        $additional = Money::isNumeric($this->additionalCharge) && Money::gt($this->additionalCharge, '0') ? Money::norm($this->additionalCharge) : '0';
        $gross = Money::add($subtotal, $additional);
        $discount = $this->discountFor($gross);
        $total = Money::max('0', Money::sub($gross, $discount));

        return ['subtotal' => $subtotal, 'additional' => bcadd($additional, '0', 2), 'discount' => bcadd($discount, '0', 2), 'total' => $total];
    }

    #[Computed]
    public function total(): string
    {
        return $this->totals['total'];
    }

    /** KHR credited by the payments confirmed on screen (or already collected, when editing). */
    #[Computed]
    public function paid(): string
    {
        if ($this->transaction) {
            return (string) $this->transaction->paid_khr;
        }

        return Money::sum(array_column($this->payments, 'credited'));
    }

    #[Computed]
    public function balance(): string
    {
        return Money::max('0', Money::sub($this->total, $this->paid));
    }

    #[Computed]
    public function rate(): string
    {
        return app(ExchangeRateService::class)->current();
    }

    /** Live "what would happen" for the amount being typed. Never saves anything. */
    #[Computed]
    public function preview(): ?array
    {
        $method = $this->activeMethod();
        if (! $method || trim($this->payAmount) === '' || Money::isZero($this->balance)) {
            return null;
        }

        try {
            return app(PaymentService::class)->quote(
                $method,
                $this->payAmount,
                $this->balance,
                trim($this->payChange) === '' ? null : $this->payChange
            ) + ['error' => null];
        } catch (ValidationException $e) {
            return ['error' => collect($e->errors())->flatten()->first()];
        }
    }

    public function activeMethod(): ?PaymentMethod
    {
        return $this->methods->firstWhere('code', $this->payMethod);
    }

    public function render()
    {
        return view('livewire.transactions.create');
    }

    /** Check the percentage as it is typed. */
    public function updatedDiscountPercent(): void
    {
        $this->resetErrorBag('discountPercent');
        if (! $this->percentIsValid()) {
            $this->addError('discountPercent', $this->t('Enter a discount from 0 to 100 %, e.g. 10 or 12.5.'));
        }
        $this->refreshComputed();
    }

    /** Blank, or a number from 0 to 100 with at most 2 decimals. */
    private function percentIsValid(): bool
    {
        $pct = trim($this->discountPercent);

        return $pct === '' || (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $pct) === 1 && (float) $pct <= 100);
    }

    /** Riel discount for the order: percentage of the gross amount, rounded half-up to whole riel. */
    private function discountFor(string $gross): string
    {
        $pct = trim($this->discountPercent);
        if ($pct === '' || ! $this->percentIsValid() || Money::isZero($pct)) {
            return '0';
        }
        // Editing an order whose percentage was not touched: keep the exact amount already saved.
        if ($this->loadedDiscount !== '' && $pct === $this->loadedPercent) {
            return Money::min($this->loadedDiscount, $gross);
        }

        return Money::round(Money::div(Money::mul($gross, $pct, 6), '100', 6), 0);
    }

    /** Computed values are cached for the whole request; clear them after anything that changes the order. */
    private function refreshComputed(): void
    {
        unset($this->services, $this->serviceMenu, $this->totals, $this->total, $this->paid, $this->balance, $this->preview);
    }

    /** "6000.00" -> "6000"; keeps decimals only when they matter. */
    private function plain(mixed $value, int $max = 0): string
    {
        $value = Money::norm($value ?? 0);
        if (! str_contains($value, '.')) {
            return $value;
        }

        return rtrim(rtrim(bcadd($value, '0', max($max, 2)), '0'), '.') ?: '0';
    }
}
