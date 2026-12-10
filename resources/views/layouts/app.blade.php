@php
    $user = auth()->user();
    $business = app(\App\Services\BusinessSettings::class)->get('business_name');

    $nav = [];
    if ($user->isAdmin()) {
        $nav[] = ['Dashboard', 'dashboard', 'layout-dashboard', 'dashboard'];
    }
    $nav[] = ['New Transaction', 'transactions.create', 'circle-plus', 'transactions.create'];
    $nav[] = ['Transactions', 'transactions.index', 'receipt', 'transactions.index|transactions.show'];
    if ($user->isAdmin()) {
        $nav[] = ['Payments', 'payments.index', 'credit-card', 'payments.*'];
    }
    if ($user->canRecordExpenses()) {
        $nav[] = ['Expenses', 'expenses.index', 'wallet', 'expenses.*'];
    }
    if ($user->isAdmin()) {
        $nav[] = ['Cash Register', 'cash-register', 'landmark', 'cash-register'];
        $nav[] = ['Daily Reports', 'reports.daily', 'calendar-days', 'reports.daily*'];
        $nav[] = ['Monthly Reports', 'reports.monthly', 'calendar-range', 'reports.monthly*'];
        $nav[] = ['Yearly Reports', 'reports.yearly', 'chart-column', 'reports.yearly*'];
        $nav[] = ['Services & Pricing', 'services.index', 'tags', 'services.*'];
        $nav[] = ['Employees', 'employees.index', 'users', 'employees.*'];
        $nav[] = ['Settings', 'settings', 'settings', 'settings'];
        $nav[] = ['Audit Log', 'audit-log', 'scroll-text', 'audit-log'];
    }
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ $business }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen" x-data="{ nav: false }" @keydown.escape.window="nav = false">

    {{-- Mobile top bar --}}
    <header class="sticky top-0 z-30 flex items-center gap-3 border-b border-slate-200 bg-white px-4 py-3 lg:hidden print:hidden">
        <button type="button" class="btn btn-ghost -ml-2 p-2" @click="nav = true" aria-label="Open menu"><x-icon name="menu" class="size-6" /></button>
        <span class="font-semibold text-slate-900">{{ $business }}</span>
    </header>

    {{-- Sidebar --}}
    <div x-show="nav" x-cloak class="fixed inset-0 z-40 bg-slate-900/40 lg:hidden print:hidden" @click="nav = false"></div>
    <aside
        class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col border-r border-slate-200 bg-white transition-transform lg:translate-x-0 print:hidden"
        :class="{ 'translate-x-0': nav }"
    >
        <div class="flex items-center gap-3 px-5 py-5">
            <span class="flex size-10 items-center justify-center rounded-xl bg-teal-600 text-white"><x-icon name="washing-machine" class="size-6" /></span>
            <div class="min-w-0">
                <p class="truncate font-bold leading-tight text-slate-900">{{ $business }}</p>
                <p class="text-xs text-slate-500">Business manager</p>
            </div>
        </div>

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4">
            @foreach ($nav as [$label, $route, $icon, $match])
                @php $active = collect(explode('|', $match))->contains(fn ($m) => request()->routeIs($m)); @endphp
                <a href="{{ route($route) }}" @click="nav = false"
                   @class([
                       'flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition',
                       'bg-teal-50 text-teal-700' => $active,
                       'text-slate-600 hover:bg-slate-100 hover:text-slate-900' => ! $active,
                   ])>
                    <x-icon :name="$icon" class="size-5 shrink-0" />
                    <span>{{ $label }}</span>
                </a>
            @endforeach
        </nav>

        <div class="border-t border-slate-200 p-4">
            <div class="flex items-center gap-3">
                <span class="flex size-9 items-center justify-center rounded-full bg-teal-100 text-sm font-bold text-teal-700">{{ $user->initials() }}</span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-semibold text-slate-900">{{ $user->name }}</p>
                    <p class="text-xs text-slate-500">{{ $user->role->label() }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost p-2" title="Sign out" aria-label="Sign out"><x-icon name="log-out" class="size-5" /></button>
                </form>
            </div>
        </div>
    </aside>

    {{-- Content --}}
    <main class="lg:pl-64 print:pl-0">
        <div class="mx-auto max-w-7xl p-4 sm:p-6 lg:p-8 print:max-w-none print:p-0">
            {{ $slot }}
        </div>
    </main>

    {{-- Toasts: flashed by the server on page load, or dispatched by Livewire components --}}
    <div
        x-data="{
            items: [],
            add(type, message) {
                const id = Date.now() + Math.random();
                this.items.push({ id, type, message });
                setTimeout(() => this.items = this.items.filter(i => i.id !== id), 6000);
            },
        }"
        x-init="@if (session('success')) add('success', @js(session('success'))); @endif @if (session('error')) add('error', @js(session('error'))); @endif"
        @toast.window="add($event.detail.type ?? 'success', $event.detail.message)"
        class="pointer-events-none fixed inset-x-0 top-4 z-[60] flex flex-col items-center gap-2 px-4 print:hidden"
        aria-live="polite"
    >
        <template x-for="item in items" :key="item.id">
            <div
                class="pointer-events-auto flex max-w-md items-start gap-3 rounded-xl px-4 py-3 text-sm font-medium text-white shadow-lg"
                :class="item.type === 'error' ? 'bg-rose-600' : 'bg-teal-700'"
                x-transition
            >
                <span x-text="item.message"></span>
                <button type="button" class="ml-2 opacity-80 hover:opacity-100" @click="items = items.filter(i => i.id !== item.id)" aria-label="Dismiss">✕</button>
            </div>
        </template>
    </div>
</body>
</html>
