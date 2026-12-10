@php use App\Support\Money; @endphp
<div>
    <x-page-header title="Services &amp; Pricing" subtitle="Prices set here are used for new orders. Orders already saved keep the price they were sold at." />

    <div class="grid gap-6 lg:grid-cols-3">
        <section class="card p-5 lg:col-span-1">
            <h2 class="mb-4 text-base font-semibold text-slate-900">{{ $editingId ? 'Edit service' : 'Add a service' }}</h2>
            <form wire:submit="save" class="space-y-4">
                <div>
                    <label for="name" class="label">Name</label>
                    <input id="name" type="text" wire:model="name" class="input" maxlength="120" placeholder="e.g. Washing" autocomplete="off">
                    @error('name') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="nameKm" class="label">Khmer name <span class="font-normal text-slate-400">(optional)</span></label>
                    <input id="nameKm" type="text" wire:model="nameKm" class="input" maxlength="120" autocomplete="off">
                    @error('nameKm') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="price" class="label">Price (៛) for one unit</label>
                    <p class="-mt-1 mb-1 text-xs text-slate-500">One unit = one load for a washer, or one 5-minute cycle for the dryer.</p>
                    <input id="price" type="text" inputmode="numeric" wire:model="price" class="input text-lg font-semibold tabular-nums" placeholder="6000" autocomplete="off">
                    @error('price') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="sortOrder" class="label">Display order <span class="font-normal text-slate-400">(optional, smaller first)</span></label>
                    <input id="sortOrder" type="text" inputmode="numeric" wire:model="sortOrder" class="input" placeholder="0">
                    @error('sortOrder') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" wire:model="isActive" class="size-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500"> Available for new orders</label>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-primary flex-1" wire:loading.attr="disabled" wire:target="save"><x-icon name="save" class="size-4" /> {{ $editingId ? 'Save changes' : 'Add service' }}</button>
                    @if ($editingId)<button type="button" wire:click="cancelEdit" class="btn btn-secondary">Cancel</button>@endif
                </div>
            </form>
        </section>

        <section class="card overflow-hidden lg:col-span-2">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50"><tr><th class="th">Service</th><th class="th text-right">Price (per unit)</th><th class="th">Status</th><th class="th"></th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($services as $s)
                        <tr wire:key="s-{{ $s->id }}" @class(['opacity-60' => ! $s->is_active])>
                            <td class="td"><span class="font-semibold text-slate-900">{{ $s->name }}</span>@if ($s->name_km)<span class="block text-xs text-slate-400">{{ $s->name_km }}</span>@endif</td>
                            <td class="td text-right font-semibold tabular-nums">{{ khr($s->price_khr) }}</td>
                            <td class="td"><x-badge :color="$s->is_active ? 'emerald' : 'slate'">{{ $s->is_active ? 'Active' : 'Inactive' }}</x-badge></td>
                            <td class="td whitespace-nowrap text-right">
                                <button type="button" wire:click="edit({{ $s->id }})" class="btn btn-ghost btn-sm">Edit</button>
                                <button type="button" wire:click="toggle({{ $s->id }})" class="btn btn-ghost btn-sm">{{ $s->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-sm text-slate-500">No services yet. Add your first one.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
</div>
