<?php

namespace App\Livewire\Employees;

use App\Enums\Role;
use App\Livewire\Concerns\RequiresAdmin;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Employee accounts. Accounts are deactivated rather than deleted so their past entries keep a name. */
#[Title('Employees')]
class Index extends Component
{
    use RequiresAdmin;

    public ?int $editingId = null;

    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $role = 'employee';

    public string $password = '';

    public bool $canRecordExpenses = false;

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
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($this->editingId)],
            'phone' => ['nullable', 'string', 'max:30'],
            'role' => ['required', Rule::enum(Role::class)],
            'password' => [$this->editingId ? 'nullable' : 'required', 'string', 'min:8', 'max:100'],
        ], [
            'password.required' => 'Set a password of at least 8 characters.',
            'password.min' => 'The password must be at least 8 characters.',
        ]);

        $newRole = Role::from($data['role']);

        if ($this->editingId) {
            $user = User::findOrFail($this->editingId);
            $isSelf = $user->id === auth()->id();

            if ($isSelf && (! $this->isActive || $newRole !== Role::Admin)) {
                $this->addError('role', 'You cannot deactivate yourself or remove your own admin access.');

                return;
            }
            if ($user->isAdmin() && ($newRole !== Role::Admin || ! $this->isActive) && User::where('role', Role::Admin->value)->where('is_active', true)->count() <= 1) {
                $this->addError('role', 'At least one active admin must remain.');

                return;
            }

            $before = $user->only(['name', 'email', 'phone', 'role', 'is_active', 'can_record_expenses']);
            $user->forceFill([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'phone' => $data['phone'] !== '' ? $data['phone'] : null,
                'role' => $newRole->value,
                'is_active' => $this->isActive,
                'can_record_expenses' => $newRole === Role::Admin ? true : $this->canRecordExpenses,
            ]);
            if ($data['password'] !== '') {
                $user->password = $data['password']; // hashed by the model cast
            }
            $user->save();

            $norm = fn (array $a) => array_map(fn ($v) => $v instanceof \BackedEnum ? $v->value : (is_bool($v) ? (int) $v : $v), $a);
            [$old, $new] = AuditLogger::diff($norm($before), $norm($user->only(array_keys($before))));
            if ($data['password'] !== '') {
                $new['password'] = 'changed';
            }
            $audit->log('employee.updated', "Employee {$user->name} updated", $user, $old, $new);
            $this->dispatch('toast', type: 'success', message: "{$user->name} updated.");
        } else {
            $user = new User;
            $user->forceFill([
                'name' => trim($data['name']),
                'email' => $data['email'],
                'phone' => $data['phone'] !== '' ? $data['phone'] : null,
                'password' => $data['password'],
                'role' => $newRole->value,
                'is_active' => $this->isActive,
                'can_record_expenses' => $newRole === Role::Admin ? true : $this->canRecordExpenses,
                'email_verified_at' => now(),
            ])->save();

            $audit->log('employee.created', "Employee {$user->name} created as {$newRole->value}", $user, null, $user->only(['name', 'email', 'role', 'can_record_expenses']) + ['role' => $newRole->value]);
            $this->dispatch('toast', type: 'success', message: "{$user->name} added.");
        }

        $this->resetForm();
    }

    public function edit(int $id): void
    {
        $this->admin();
        $u = User::findOrFail($id);
        $this->editingId = $u->id;
        $this->name = $u->name;
        $this->email = $u->email;
        $this->phone = (string) $u->phone;
        $this->role = $u->role->value;
        $this->password = '';
        $this->canRecordExpenses = $u->can_record_expenses;
        $this->isActive = $u->is_active;
        $this->resetErrorBag();
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'name', 'email', 'phone', 'password', 'canRecordExpenses']);
        $this->role = 'employee';
        $this->isActive = true;
        $this->resetErrorBag();
    }

    public function render()
    {
        return view('livewire.employees.index', [
            'users' => User::orderByDesc('is_active')->orderBy('role')->orderBy('name')->get(),
            'roles' => Role::cases(),
        ]);
    }
}
