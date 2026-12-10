@php $isAdmin = auth()->user()->isAdmin(); @endphp
<div>
    <x-page-header title="Expenses" :subtitle="$this->rangeLabel().' · money spent running the business, kept separate from income'">
        <x-slot:actions>
            <button type="button" onclick="window.print()" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> Print</button>
            <button type="button" wire:click="exportCsv" class="btn btn-secondary"><x-icon name="download" class="size-4" /> Export CSV</button>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-6 lg:grid-cols-3">

        {{-- Form --}}
        <div class="lg:col-span-1 print:hidden">
            <section class="card p-5 lg:sticky lg:top-6">
                <h2 class="mb-4 text-base font-semibold text-slate-900">{{ $editingId ? 'Edit expense' : 'Record an expense' }}</h2>

                @if ($canRecord)
                    <form wire:submit="save" class="space-y-4">
                        <div>
                            <label for="description" class="label">What was it for?</label>
                            <input id="description" type="text" wire:model="description" class="input" maxlength="255" placeholder="e.g. Detergent 5 kg" autocomplete="off">
                            @error('description') <p class="field-error">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="categoryId" class="label">Category</label>
                            <select id="categoryId" wire:model="categoryId" class="input">
                                <option value="">Choose…</option>
                                @foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                            @error('categoryId') <p class="field-error">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <span class="label">Paid from</span>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach ($registers as $r)
                                    <button type="button" wire:click="$set('registerId', '{{ $r->id }}')" wire:key="src-{{ $r->id }}"
                                        @class([
                                            'rounded-xl border-2 px-2 py-2.5 text-center text-xs font-semibold leading-tight transition focus:outline-none focus-visible:ring-2 focus-visible:ring-teal-500',
                                            'border-teal-500 bg-teal-50 text-teal-800' => (string) $r->id === $registerId,
                                            'border-slate-200 bg-white text-slate-600 hover:border-teal-300' => (string) $r->id !== $registerId,
                                        ])>
                                        {{ str_replace(['Register', 'Account '], ['', ''], $r->name) }}<span class="block font-normal opacity-70">{{ $r->currency->symbol() }} {{ $r->currency->value }}</span>
                                    </button>
                                @endforeach
                            </div>
                            @error('registerId') <p class="field-error">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label for="amount" class="label">Amount ({{ $selectedRegister?->currency->value }})</label>
                            <div class="relative">
                                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-lg font-semibold text-slate-400">{{ $selectedRegister?->currency->symbol() }}</span>
                                <input id="amount" type="text" inputmode="decimal" wire:model="amount" class="input !py-3 !pl-9 text-lg font-bold tabular-nums" autocomplete="off" placeholder="{{ $selectedRegister?->currency->value === 'USD' ? '0.00' : '0' }}">
                            </div>
                            @error('amount') <p class="field-error">{{ $message }}</p> @enderror
                            <p class="mt-1 text-xs text-slate-500">The date and time are recorded automatically.</p>
                        </div>

                        <div class="flex gap-2">
                            <button type="submit" wire:loading.attr="disabled" wire:target="save" class="btn btn-primary btn-lg flex-1"><x-icon name="save" class="size-5" /> {{ $editingId ? 'Save changes' : 'Record expense' }}</button>
                            @if ($editingId)<button type="button" wire:click="cancelEdit" class="btn btn-secondary btn-lg">Cancel</button>@endif
                        </div>
                    </form>
                @else
                    <p class="text-sm text-slate-500">You can view expenses, but only people the owner has authorised can record them.</p>
                @endif
            </section>
        </div>

        {{-- List --}}
        <div class="space-y-5 lg:col-span-2">
            <div class="card p-4 print:hidden">
                <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="sm:col-span-2 xl:col-span-4">
                        <div class="relative">
                            <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                            <input type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Search description or expense ID" aria-label="Search expenses">
                        </div>
                    </div>
                    <select wire:model.live="range" class="input" aria-label="Date range">
                        @foreach ($this->rangeOptions() as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                    </select>
                    <select wire:model.live="categoryFilter" class="input" aria-label="Category">
                        <option value="">All categories</option>
                        @foreach ($allCategories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                    </select>
                    <select wire:model.live="sourceFilter" class="input" aria-label="Paid from">
                        <option value="">All sources</option>
                        @foreach ($registers as $r)<option value="{{ $r->id }}">{{ $r->name }}</option>@endforeach
                    </select>
                    <button type="button" wire:click="clearFilters" class="btn btn-secondary"><x-icon name="rotate-ccw" class="size-4" /> Reset</button>
                    @if ($range === 'custom')
                        <input type="date" wire:model.live="from" class="input" aria-label="From"><input type="date" wire:model.live="to" class="input" aria-label="To">
                    @endif
                </div>
            </div>

            <div class="grid gap-3 sm:grid-cols-2">
                <x-stat label="KHR expenses" :value="khr($totals->get('KHR')->amount ?? 0)" :sub="($totals->get('KHR')->n ?? 0).' expenses · KHR cash + ABA'" icon="banknote-arrow-down" tone="rose" />
                <x-stat label="USD expenses" :value="usd($totals->get('USD')->amount ?? 0)" :sub="($totals->get('USD')->n ?? 0).' expenses'" icon="banknote-arrow-down" tone="amber" />
            </div>

            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50"><tr><th class="th">Expense</th><th class="th">Date &amp; time</th><th class="th">Category</th><th class="th">Paid from</th><th class="th text-right">Amount</th><th class="th">By</th>@if ($isAdmin)<th class="th print:hidden"></th>@endif</tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($expenses as $e)
                                <tr wire:key="exp-{{ $e->id }}" @class(['opacity-50' => $e->isVoided()])>
                                    <td class="td"><span @class(['font-medium text-slate-900', 'line-through' => $e->isVoided()])>{{ $e->description }}</span><span class="block text-xs text-slate-400">{{ $e->code }}@if ($e->isVoided()) · voided: {{ $e->void_reason }}@endif</span></td>
                                    <td class="td whitespace-nowrap">{{ $e->expensed_at->format('j M Y') }}<span class="block text-xs text-slate-400">{{ $e->expensed_at->format('h:i A') }}</span></td>
                                    <td class="td">{{ $e->category?->name }}</td>
                                    <td class="td whitespace-nowrap">{{ $e->register?->name }}</td>
                                    <td class="td whitespace-nowrap text-right font-semibold tabular-nums">{{ money($e->amount, $e->currency) }}</td>
                                    <td class="td whitespace-nowrap text-slate-500">{{ $e->recorder?->name }}</td>
                                    @if ($isAdmin)
                                        <td class="td whitespace-nowrap text-right print:hidden">
                                            @can('update', $e)<button type="button" wire:click="edit({{ $e->id }})" class="btn btn-ghost btn-sm">Edit</button>@endcan
                                            @can('void', $e)<button type="button" wire:click="openVoid({{ $e->id }})" class="btn btn-ghost btn-sm text-rose-600">Void</button>@endcan
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $isAdmin ? 7 : 6 }}" class="px-4 py-12 text-center text-sm text-slate-500">No expenses match these filters.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($expenses->hasPages())<div class="border-t border-slate-200 px-4 py-3 print:hidden">{{ $expenses->links() }}</div>@endif
            </div>
        </div>
    </div>

    @if ($voidingId)
        <div class="fixed inset-0 z-[70] flex items-end justify-center bg-slate-900/50 p-4 sm:items-center" role="dialog" aria-modal="true">
            <div class="card w-full max-w-md p-6 shadow-xl" @click.outside="$wire.closeVoid()">
                <h3 class="text-lg font-bold text-slate-900">Void this expense?</h3>
                <p class="mt-2 text-sm text-slate-600">It will no longer reduce your balances or profit, but stays listed (struck through) and in the audit log.</p>
                <div class="mt-4">
                    <label for="reason" class="label">Reason (required)</label>
                    <input id="reason" type="text" wire:model="reason" wire:keydown.enter="confirmVoid" class="input" maxlength="255" autofocus>
                    @error('reason') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeVoid" class="btn btn-secondary">Keep it</button>
                    <button type="button" wire:click="confirmVoid" class="btn btn-danger">Void expense</button>
                </div>
            </div>
        </div>
    @endif
</div>
