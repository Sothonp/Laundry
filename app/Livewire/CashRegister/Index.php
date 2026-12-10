<?php

namespace App\Livewire\CashRegister;

use App\Livewire\Concerns\HandlesServiceErrors;
use App\Models\CashRegister;
use App\Models\CashRegisterMovement;
use App\Services\CashRegisterService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Cash Register')]
class Index extends Component
{
    use HandlesServiceErrors;

    #[Url]
    public string $date = '';

    /** @var array<int, string> counted amount per register id */
    public array $actual = [];

    /** @var array<int, string> */
    public array $notes = [];

    // Manual cash in / out
    public string $moveRegister = '';

    public string $moveDirection = 'out';

    public string $moveAmount = '';

    public string $moveCategory = 'owner_withdrawal';

    public string $moveNote = '';

    public ?int $voidingId = null;

    public string $voidReason = '';

    // Starting balance editor
    public ?int $startingFor = null;

    public string $startBalance = '';

    public string $startDate = '';

    public function mount(): void
    {
        $this->date = $this->validDate($this->date) ?? CarbonImmutable::today()->toDateString();
        $this->moveRegister = (string) CashRegister::orderBy('sort_order')->value('id');
    }

    public function updatedDate(): void
    {
        $this->date = $this->validDate($this->date) ?? CarbonImmutable::today()->toDateString();
        $this->reset(['actual', 'notes']);
    }

    public function previous(): void
    {
        $this->date = CarbonImmutable::parse($this->date)->subDay()->toDateString();
        $this->reset(['actual', 'notes']);
    }

    public function next(): void
    {
        $this->date = CarbonImmutable::parse($this->date)->addDay()->toDateString();
        $this->reset(['actual', 'notes']);
    }

    public function today(): void
    {
        $this->date = CarbonImmutable::today()->toDateString();
        $this->reset(['actual', 'notes']);
    }

    public function reconcile(int $registerId, CashRegisterService $service): void
    {
        $register = CashRegister::findOrFail($registerId);
        $this->resetErrorBag("actual.{$registerId}");

        try {
            $rec = $service->reconcile($register, $this->date, $this->actual[$registerId] ?? '', $this->notes[$registerId] ?? null, auth()->user());
        } catch (ValidationException $e) {
            $this->addError("actual.{$registerId}", collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        unset($this->actual[$registerId], $this->notes[$registerId]);
        $diff = $rec->difference;
        $this->toast($register->name.' reconciled'.(bccomp((string) $diff, '0', 2) === 0 ? ': exact match.' : ': difference '.money($diff, $register->currency).'.'));
    }

    public function addMovement(CashRegisterService $service): void
    {
        $this->resetErrorBag();
        $register = CashRegister::find($this->moveRegister);
        if (! $register) {
            $this->addError('moveRegister', 'Choose an account.');

            return;
        }

        try {
            $service->addMovement($register, $this->moveDirection, $this->moveAmount, $this->moveCategory, $this->moveNote, auth()->user());
        } catch (ValidationException $e) {
            $this->failWith($e, ['amount' => 'moveAmount', 'category' => 'moveCategory', 'direction' => 'moveDirection']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->reset(['moveAmount', 'moveNote']);
        $this->toast('Cash movement recorded.');
    }

    public function openVoid(int $id): void
    {
        $this->voidingId = $id;
        $this->voidReason = '';
        $this->resetErrorBag();
    }

    public function closeVoid(): void
    {
        $this->reset(['voidingId', 'voidReason']);
    }

    public function confirmVoid(CashRegisterService $service): void
    {
        try {
            $service->voidMovement(CashRegisterMovement::findOrFail($this->voidingId), $this->voidReason, auth()->user());
        } catch (ValidationException $e) {
            $this->failWith($e, ['reason' => 'voidReason']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->closeVoid();
        $this->toast('Cash movement voided.');
    }

    public function editStarting(int $registerId): void
    {
        $register = CashRegister::findOrFail($registerId);
        $this->startingFor = $registerId;
        $this->startBalance = rtrim(rtrim((string) $register->initial_balance, '0'), '.') ?: '0';
        $this->startDate = $register->initial_date?->toDateString() ?? CarbonImmutable::today()->toDateString();
        $this->resetErrorBag();
    }

    public function saveStarting(CashRegisterService $service): void
    {
        $register = CashRegister::findOrFail($this->startingFor);

        try {
            $service->setStartingBalance($register, $this->startBalance, $this->validDate($this->startDate) ?? CarbonImmutable::today()->toDateString(), auth()->user());
        } catch (ValidationException $e) {
            $this->failWith($e, ['balance' => 'startBalance']);

            return;
        } catch (AuthorizationException $e) {
            $this->denied($e);

            return;
        }

        $this->reset(['startingFor', 'startBalance', 'startDate']);
        $this->toast('Starting balance saved.');
    }

    private function validDate(?string $value): ?string
    {
        try {
            return $value && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? CarbonImmutable::createFromFormat('Y-m-d', $value)->toDateString() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function render(CashRegisterService $service)
    {
        $date = $this->validDate($this->date) ?? CarbonImmutable::today()->toDateString();

        return view('livewire.cash-register.index', [
            'date' => $date,
            'summaries' => $service->registers()->map(fn ($r) => $service->summary($r, $date)),
            'registers' => CashRegister::orderBy('sort_order')->get(),
            'movements' => CashRegisterMovement::with(['register', 'creator'])->where('movement_date', $date)->orderBy('occurred_at')->get(),
            'categories' => CashRegisterMovement::CATEGORIES,
        ]);
    }
}
