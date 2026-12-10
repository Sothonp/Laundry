<?php

namespace App\Livewire\Services;

use App\Livewire\Concerns\RequiresAdmin;
use App\Models\Service;
use App\Services\AuditLogger;
use App\Support\Money;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Services & Pricing. Services are never deleted: they are deactivated, so old orders keep their history. */
#[Title('Services & Pricing')]
class Index extends Component
{
    use RequiresAdmin;

    public ?int $editingId = null;

    public string $name = '';

    public string $nameKm = '';

    public string $price = '';

    public string $sortOrder = '';

    public bool $isActive = true;

    public function mount(): void
    {
        $this->admin();
    }

    public function save(AuditLogger $audit): void
    {
        $this->admin();

        $data = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'nameKm' => ['nullable', 'string', 'max:120'],
            // 'numeric' makes gt:0 compare the number (without it, Laravel compares the string's length)
            'price' => ['required', 'regex:/^\d{1,12}$/', 'numeric', 'gt:0'],
            'sortOrder' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ], [
            'price.regex' => 'Enter the price as a whole number of riel, e.g. 6000.',
            'price.gt' => 'The price must be greater than zero.',
        ]);

        $attrs = [
            'name' => trim($data['name']),
            'name_km' => $data['nameKm'] !== '' ? trim((string) $data['nameKm']) : null,
            'price_khr' => $data['price'].'.00',
            'is_active' => $this->isActive,
            'sort_order' => $data['sortOrder'] !== '' && $data['sortOrder'] !== null ? (int) $data['sortOrder'] : 0,
        ];

        if ($this->editingId) {
            $service = Service::findOrFail($this->editingId);
            $before = $service->only(['name', 'name_km', 'price_khr', 'is_active', 'sort_order']);
            $service->update($attrs);
            [$old, $new] = AuditLogger::diff(
                array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $before),
                array_map(fn ($v) => is_bool($v) ? (int) $v : $v, $service->only(array_keys($before)))
            );
            if ($old || $new) {
                $audit->log('service.updated', "Service '{$service->name}' updated", $service, $old, $new);
            }
            $this->dispatch('toast', type: 'success', message: "{$service->name} updated. Existing orders keep the price they were sold at.");
        } else {
            $service = Service::create($attrs + ['code' => $this->uniqueCode($attrs['name'])]);
            $audit->log('service.created', "Service '{$service->name}' created at ".Money::format($service->price_khr), $service, null, $service->only(['name', 'price_khr']));
            $this->dispatch('toast', type: 'success', message: "{$service->name} added.");
        }

        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $this->admin();
        $s = Service::findOrFail($id);
        $this->editingId = $s->id;
        $this->name = $s->name;
        $this->nameKm = (string) $s->name_km;
        $this->price = (string) (int) $s->price_khr;
        $this->sortOrder = (string) $s->sort_order;
        $this->isActive = $s->is_active;
        $this->resetErrorBag();
    }

    public function toggle(int $id, AuditLogger $audit): void
    {
        $this->admin();
        $s = Service::findOrFail($id);
        $s->update(['is_active' => ! $s->is_active]);
        $audit->log('service.updated', "Service '{$s->name}' ".($s->is_active ? 'activated' : 'deactivated'), $s, ['is_active' => ! $s->is_active], ['is_active' => $s->is_active]);
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'nameKm', 'price', 'sortOrder']);
        $this->isActive = true;
        $this->resetErrorBag();
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'service';
        $code = $base;
        $i = 2;
        while (Service::withTrashed()->where('code', $code)->exists()) {
            $code = $base.'_'.$i++;
        }

        return $code;
    }

    public function render()
    {
        return view('livewire.services.index', ['services' => Service::ordered()->get()]);
    }
}
