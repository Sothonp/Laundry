@php use App\Support\Money; $cats = $data['report']['expenses']['by_category']; @endphp
<section class="card overflow-hidden">
    <div class="px-5 pt-5"><h3 class="font-semibold text-slate-900">Expenses by category</h3><p class="text-xs text-slate-500">Each currency is shown as it was paid.</p></div>
    <table class="mt-3 min-w-full divide-y divide-slate-200 border-t border-slate-200">
        <thead class="bg-slate-50"><tr><th class="th">Category</th><th class="th text-right">KHR</th><th class="th text-right">USD</th><th class="th text-right">Count</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($cats as $c)
                <tr><td class="td">{{ $c['name'] }}</td><td class="td text-right tabular-nums">{{ khr($c['KHR']) }}</td><td class="td text-right tabular-nums">{{ usd($c['USD']) }}</td><td class="td text-right tabular-nums">{{ $c['count'] }}</td></tr>
            @empty
                <tr><td colspan="4" class="px-4 py-8 text-center text-sm text-slate-500">No expenses recorded in this period.</td></tr>
            @endforelse
        </tbody>
        @if (count($cats))
            <tfoot class="bg-slate-50 font-semibold"><tr><td class="td font-semibold">Total</td><td class="td text-right tabular-nums">{{ khr($data['report']['expenses']['KHR']) }}</td><td class="td text-right tabular-nums">{{ usd($data['report']['expenses']['USD']) }}</td><td class="td text-right tabular-nums">{{ $data['report']['expenses']['count'] }}</td></tr></tfoot>
        @endif
    </table>
</section>
