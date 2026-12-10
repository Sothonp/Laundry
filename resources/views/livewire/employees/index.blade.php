<div>
    <x-page-header title="Employees" subtitle="Admins can do everything. Employees can create transactions, record payments and view history; expenses only if you allow it." />

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-5 lg:col-span-1">
            <h2 class="mb-4 text-base font-semibold text-slate-900">{{ $editingId ? 'Edit account' : 'Add an employee' }}</h2>
            <form wire:submit="save" class="space-y-4" autocomplete="off">
                <div>
                    <label for="name" class="label">Full name</label>
                    <input id="name" type="text" wire:model="name" class="input" maxlength="120" autocomplete="off">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email" class="label">Email (used to sign in)</label>
                    <input id="email" type="email" wire:model="email" class="input" maxlength="190" autocomplete="off">
                    @error('email') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone" class="label">Phone <span class="font-normal text-slate-400">(optional)</span></label>
                    <input id="phone" type="tel" wire:model="phone" class="input" maxlength="30" autocomplete="off">
                    @error('phone') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="role" class="label">Role</label>
                    <select id="role" wire:model.live="role" class="input">@foreach ($roles as $r)<option value="{{ $r->value }}">{{ $r->label() }}</option>@endforeach</select>
                    @error('role') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="password" class="label">{{ $editingId ? 'New password' : 'Password' }} @if ($editingId)<span class="font-normal text-slate-400">(leave empty to keep)</span>@endif</label>
                    <input id="password" type="password" wire:model="password" class="input" autocomplete="new-password">
                    @error('password') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                @if ($role === 'employee')
                    <label class="flex items-start gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="canRecordExpenses" class="mt-0.5 size-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500"> <span>Allowed to record expenses</span></label>
                @endif
                <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="isActive" class="size-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500"> Account is active (can sign in)</label>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary flex-1" wire:loading.attr="disabled" wire:target="save"><x-icon name="save" class="size-4" /> {{ $editingId ? 'Save changes' : 'Add employee' }}</button>
                    @if ($editingId)<button type="button" wire:click="cancelEdit" class="btn btn-secondary">Cancel</button>@endif
                </div>
            </form>
        </section>

        <section class="card overflow-hidden lg:col-span-2">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50"><tr><th class="th">Name</th><th class="th">Role</th><th class="th">Expenses</th><th class="th">Last sign-in</th><th class="th">Status</th><th class="th"></th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($users as $u)
                            <tr wire:key="u-{{ $u->id }}" @class(['opacity-60' => ! $u->is_active])>
                                <td class="td"><span class="font-semibold text-slate-900">{{ $u->name }}</span>@if ($u->id === auth()->id())<span class="ml-1 text-xs text-slate-400">(you)</span>@endif<span class="block text-xs text-slate-400">{{ $u->email }}</span></td>
                                <td class="td"><x-badge :color="$u->isAdmin() ? 'violet' : 'slate'">{{ $u->role->label() }}</x-badge></td>
                                <td class="td text-sm">{{ $u->canRecordExpenses() ? 'Allowed' : '—' }}</td>
                                <td class="td whitespace-nowrap text-xs text-slate-500">{{ $u->last_login_at?->format('j M Y, h:i A') ?? 'never' }}</td>
                                <td class="td"><x-badge :color="$u->is_active ? 'emerald' : 'rose'">{{ $u->is_active ? 'Active' : 'Deactivated' }}</x-badge></td>
                                <td class="td text-right"><button type="button" wire:click="edit({{ $u->id }})" class="btn btn-ghost btn-sm">Edit</button></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
