<div>
    <x-page-header title="Transactions" :subtitle="$this->rangeLabel().' · '.$transactions->total().' '.\Illuminate\Support\Str::plural('transaction', $transactions->total())">
        <x-slot:actions>
            <a href="{{ route('transactions.create') }}" class="btn btn-primary"><x-icon name="circle-plus" class="size-4" /> New transaction</a>
        </x-slot:actions>
    </x-page-header>

    <div class="card mb-5 p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div class="lg:col-span-2">
                <label for="search" class="label">Search</label>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                    <input id="search" type="search" wire:model.live.debounce.300ms="search" class="input pl-9" placeholder="Transaction ID, customer name or phone">
                </div>
            </div>
            <div>
                <label for="range" class="label">Date</label>
                <select id="range" wire:model.live="range" class="input">
                    @foreach ($this->rangeOptions() as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="paymentStatus" class="label">Payment status</label>
                <select id="paymentStatus" wire:model.live="paymentStatus" class="input">
                    <option value="">Any</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}">{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
            @if ($range === 'custom')
                <div>
                    <label for="from" class="label">From</label>
                    <input id="from" type="date" wire:model.live="from" class="input">
                </div>
                <div>
                    <label for="to" class="label">To</label>
                    <input id="to" type="date" wire:model.live="to" class="input">
                </div>
            @endif
            <div>
                <label for="serviceId" class="label">Service</label>
                <select id="serviceId" wire:model.live="serviceId" class="input">
                    <option value="">Any service</option>
                    @foreach ($services as $s)
                        <option value="{{ $s->id }}">{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="method" class="label">Paid with</label>
                <select id="method" wire:model.live="method" class="input">
                    <option value="">Any method</option>
                    @foreach ($methods as $m)
                        <option value="{{ $m->code }}">{{ $m->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="status" class="label">Order status</label>
                <select id="status" wire:model.live="status" class="input">
                    <option value="">Active and cancelled</option>
                    <option value="active">Active</option>
                    <option value="cancelled">Cancelled</option>
                </select>
            </div>
            <div class="flex items-end">
                <button type="button" wire:click="clearFilters" class="btn btn-secondary w-full"><x-icon name="rotate-ccw" class="size-4" /> Reset</button>
            </div>
        </div>
    </div>

    <div class="card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200">
                <thead class="bg-slate-50">
                    <tr>
                        <th class="th px-5 py-4 text-sm">Transaction</th>
                        <th class="th px-5 py-4 text-sm">Date &amp; time</th>
                        <th class="th px-5 py-4 text-sm">Customer</th>
                        <th class="th px-5 py-4 text-sm">Services</th>
                        <th class="th px-5 py-4 text-sm text-right">Total</th>
                        <th class="th px-5 py-4 text-sm text-right">Paid</th>
                        <th class="th px-5 py-4 text-sm">Status</th>
                        <th class="th px-5 py-4 text-sm">Employee</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($transactions as $t)
                        <tr wire:key="t-{{ $t->id }}" @class(['hover:bg-slate-50', 'opacity-60' => $t->isCancelled()])>
                            <td class="td px-5 py-5 text-base whitespace-nowrap font-semibold"><a href="{{ route('transactions.show', $t->code) }}" class="text-teal-700 hover:underline">{{ $t->code }}</a></td>
                            <td class="td px-5 py-5 text-base whitespace-nowrap">{{ $t->transacted_at->format('j M Y') }}<span class="block text-sm text-slate-400">{{ $t->transacted_at->format('h:i A') }}</span></td>
                            <td class="td px-5 py-5 text-base">{{ $t->customer?->displayName() ?? 'Walk-in' }}</td>
                            <td class="td px-5 py-5 text-base text-slate-600">{{ $t->items->map(fn ($i) => $i->service_name.' ×'.rtrim(rtrim($i->quantity, '0'), '.'))->implode(', ') }}</td>
                            <td class="td px-5 py-5 text-base whitespace-nowrap text-right font-semibold tabular-nums">{{ khr($t->total_khr) }}</td>
                            <td class="td px-5 py-5 text-base whitespace-nowrap text-right tabular-nums">{{ khr($t->paid_khr) }}</td>
                            <td class="td px-5 py-5 text-base whitespace-nowrap">
                                @if ($t->isCancelled())
                                    <x-badge color="rose" class="px-3 py-1 text-sm">Cancelled</x-badge>
                                @else
                                    <x-badge :color="$t->payment_status->color()" class="px-3 py-1 text-sm">{{ $t->payment_status->label() }}</x-badge>
                                    @if (\App\Support\Money::gt($t->balanceKhr(), 0))
                                        <span class="ml-1 text-sm font-medium text-rose-600">{{ khr($t->balanceKhr()) }} due</span>
                                    @endif
                                @endif
                            </td>
                            <td class="td px-5 py-5 text-base whitespace-nowrap text-slate-500">{{ $t->creator?->name }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-5 py-14 text-center text-base text-slate-500">No transactions match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($transactions->hasPages())
            <div class="border-t border-slate-200 px-4 py-3">{{ $transactions->links() }}</div>
        @endif
    </div>
</div>
