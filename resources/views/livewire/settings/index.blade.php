<div>
    <x-page-header title="Settings" subtitle="Business details, exchange rate and expense categories." />

    <div class="grid gap-6 lg:grid-cols-2">

        {{-- Exchange rate --}}
        <section class="card p-5">
            <div class="mb-4 flex items-start justify-between gap-3">
                <div><h2 class="text-base font-semibold text-slate-900">Exchange rate</h2><p class="text-sm text-slate-500">Used to turn USD into riel. Set by you, never fetched automatically.</p></div>
                <div class="text-right"><p class="stat-label">Current</p><p class="text-2xl font-bold tabular-nums text-teal-700" data-testid="current-rate">៛{{ number_format((float) $currentRate) }}</p><p class="text-xs text-slate-500">per $1</p></div>
            </div>

            <form wire:submit="saveRate" class="space-y-3">
                <div>
                    <label for="newRate" class="label">New rate (KHR for 1 USD)</label>
                    <input id="newRate" type="text" inputmode="decimal" wire:model="newRate" class="input text-lg font-semibold tabular-nums" placeholder="4000" autocomplete="off">
                    @error('newRate') <p class="field-error">{{ $message }}</p> @enderror
                </div>
                <input type="text" wire:model="rateNote" class="input" maxlength="255" placeholder="Note (optional)">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveRate"><x-icon name="refresh-cw" class="size-4" /> Set new rate</button>
            </form>
            <p class="mt-3 rounded-xl bg-slate-50 p-3 text-xs text-slate-600">Every payment and expense stores the rate it was recorded with. Changing the rate affects <strong>new</strong> entries only; daily, monthly and yearly reports for past dates never change.</p>

            <h3 class="mb-2 mt-5 text-sm font-semibold text-slate-700">Rate history</h3>
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($history as $h)
                    <li class="flex items-center justify-between gap-3 py-2" wire:key="rate-{{ $h->id }}">
                        <span class="font-semibold tabular-nums">៛{{ number_format((float) $h->usd_to_khr) }}</span>
                        <span class="flex-1 truncate text-xs text-slate-400">{{ $h->note }}</span>
                        <span class="whitespace-nowrap text-xs text-slate-500">{{ $h->effective_at->format('j M Y, h:i A') }} · {{ $h->setBy?->name ?? 'System' }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Business profile --}}
        <section class="card p-5">
            <h2 class="text-base font-semibold text-slate-900">Business details</h2>
            <p class="mb-4 text-sm text-slate-500">Printed on receipts and reports.</p>
            <form wire:submit="saveProfile" class="space-y-3">
                <div><label for="businessName" class="label">Business name</label><input id="businessName" type="text" wire:model="businessName" class="input" maxlength="120">@error('businessName') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div><label for="businessPhone" class="label">Phone</label><input id="businessPhone" type="text" wire:model="businessPhone" class="input" maxlength="60">@error('businessPhone') <p class="field-error">{{ $message }}</p> @enderror</div>
                    <div><label for="businessEmail" class="label">Email</label><input id="businessEmail" type="email" wire:model="businessEmail" class="input" maxlength="120">@error('businessEmail') <p class="field-error">{{ $message }}</p> @enderror</div>
                </div>
                <div><label for="businessAddress" class="label">Address</label><input id="businessAddress" type="text" wire:model="businessAddress" class="input" maxlength="255">@error('businessAddress') <p class="field-error">{{ $message }}</p> @enderror</div>
                <div><label for="receiptFooter" class="label">Receipt footer</label><input id="receiptFooter" type="text" wire:model="receiptFooter" class="input" maxlength="255">@error('receiptFooter') <p class="field-error">{{ $message }}</p> @enderror</div>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="saveProfile"><x-icon name="save" class="size-4" /> Save details</button>
            </form>
        </section>

        {{-- Expense categories --}}
        <section class="card p-5">
            <h2 class="text-base font-semibold text-slate-900">Expense categories</h2>
            <p class="mb-4 text-sm text-slate-500">Deactivate a category to hide it from new expenses; old expenses keep it.</p>
            <form wire:submit="addCategory" class="mb-4 flex gap-2">
                <input type="text" wire:model="newCategory" class="input" maxlength="80" placeholder="New category name" aria-label="New category">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="addCategory"><x-icon name="plus" class="size-4" /> Add</button>
            </form>
            @error('newCategory') <p class="field-error mb-2">{{ $message }}</p> @enderror
            <ul class="divide-y divide-slate-100">
                @foreach ($categories as $c)
                    <li class="flex items-center justify-between py-2 text-sm" wire:key="cat-{{ $c->id }}">
                        <span @class(['text-slate-400 line-through' => ! $c->is_active])>{{ $c->name }}</span>
                        <button type="button" wire:click="toggleCategory({{ $c->id }})" class="btn btn-ghost btn-sm">{{ $c->is_active ? 'Deactivate' : 'Activate' }}</button>
                    </li>
                @endforeach
            </ul>
        </section>

        {{-- Payment methods (read-only) --}}
        <section class="card p-5">
            <h2 class="text-base font-semibold text-slate-900">Payment methods</h2>
            <p class="mb-4 text-sm text-slate-500">KHR cash, USD cash and ABA KHQR each keep their own balance and are never mixed.</p>
            <ul class="divide-y divide-slate-100">
                @foreach ($methods as $m)
                    <li class="flex items-center justify-between gap-3 py-2.5 text-sm">
                        <div><p class="font-semibold text-slate-900">{{ $m->name }}</p><p class="text-xs text-slate-500">{{ $m->currency->value }} · {{ $m->register?->name }}</p></div>
                        <x-badge :color="$m->provider === 'manual' ? 'teal' : 'blue'">{{ $m->provider === 'manual' ? 'Manual entry' : $m->provider }}</x-badge>
                    </li>
                @endforeach
            </ul>
            <p class="mt-4 rounded-xl bg-blue-50 p-3 text-xs text-blue-900">
                <strong>ABA KHQR is recorded manually.</strong> Staff confirm the money arrived in the ABA app, then enter the amount. There is no bank connection. A future ABA PayWay integration can be added without rewriting the app (see <code>docs/ABA_INTEGRATION.md</code>).
            </p>
        </section>
    </div>
</div>
