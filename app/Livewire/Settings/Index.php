<?php

namespace App\Livewire\Settings;

use App\Livewire\Concerns\HandlesServiceErrors;
use App\Livewire\Concerns\RequiresAdmin;
use App\Models\ExchangeRate;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Services\AuditLogger;
use App\Services\BusinessSettings;
use App\Services\ExchangeRateService;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Settings')]
class Index extends Component
{
    use HandlesServiceErrors, RequiresAdmin;

    // Business profile
    public string $businessName = '';

    public string $businessPhone = '';

    public string $businessEmail = '';

    public string $businessAddress = '';

    public string $receiptFooter = '';

    // Exchange rate
    public string $newRate = '';

    public string $rateNote = '';

    // Expense categories
    public string $newCategory = '';

    public function mount(BusinessSettings $settings): void
    {
        $this->admin();
        $s = $settings->all();
        $this->businessName = $s['business_name'];
        $this->businessPhone = $s['business_phone'];
        $this->businessEmail = $s['business_email'];
        $this->businessAddress = $s['business_address'];
        $this->receiptFooter = $s['receipt_footer'];
    }

    public function saveProfile(BusinessSettings $settings, AuditLogger $audit): void
    {
        $this->admin();
        $data = $this->validate([
            'businessName' => ['required', 'string', 'max:120'],
            'businessPhone' => ['nullable', 'string', 'max:60'],
            'businessEmail' => ['nullable', 'email', 'max:120'],
            'businessAddress' => ['nullable', 'string', 'max:255'],
            'receiptFooter' => ['nullable', 'string', 'max:255'],
        ]);

        $before = $settings->all();
        $settings->setMany([
            'business_name' => trim($data['businessName']),
            'business_phone' => trim((string) $data['businessPhone']),
            'business_email' => trim((string) $data['businessEmail']),
            'business_address' => trim((string) $data['businessAddress']),
            'receipt_footer' => trim((string) $data['receiptFooter']),
        ]);
        [$old, $new] = AuditLogger::diff($before, $settings->all());
        if ($old || $new) {
            $audit->log('settings.updated', 'Business profile updated', null, $old, $new);
        }

        $this->toast('Business details saved. They appear on receipts and reports.');
    }

    public function saveRate(ExchangeRateService $rates): void
    {
        $this->admin();

        try {
            $row = $rates->set($this->newRate, auth()->user(), trim($this->rateNote) !== '' ? trim($this->rateNote) : null);
        } catch (ValidationException $e) {
            $this->failWith($e, ['rate' => 'newRate']);

            return;
        }

        $this->reset(['newRate', 'rateNote']);
        $this->toast('Exchange rate set to ៛'.number_format((float) $row->usd_to_khr).' per $1. Past reports are unchanged.');
    }

    public function addCategory(AuditLogger $audit): void
    {
        $this->admin();
        $data = $this->validate(['newCategory' => ['required', 'string', 'min:2', 'max:80', 'unique:expense_categories,name']], [
            'newCategory.unique' => 'That category already exists.',
        ]);

        $cat = ExpenseCategory::create(['name' => trim($data['newCategory']), 'sort_order' => (int) ExpenseCategory::max('sort_order') + 1]);
        $audit->log('expense_category.created', "Expense category '{$cat->name}' added", $cat);
        $this->reset('newCategory');
        $this->toast('Category added.');
    }

    public function toggleCategory(int $id, AuditLogger $audit): void
    {
        $this->admin();
        $cat = ExpenseCategory::findOrFail($id);
        $cat->update(['is_active' => ! $cat->is_active]);
        $audit->log('expense_category.updated', "Expense category '{$cat->name}' ".($cat->is_active ? 'activated' : 'deactivated'), $cat);
    }

    public function render(ExchangeRateService $rates)
    {
        return view('livewire.settings.index', [
            'currentRate' => $rates->current(),
            'history' => ExchangeRate::with('setBy')->orderByDesc('effective_at')->orderByDesc('id')->limit(12)->get(),
            'categories' => ExpenseCategory::orderBy('sort_order')->get(),
            'methods' => PaymentMethod::with('register')->orderBy('sort_order')->get(),
        ]);
    }
}
