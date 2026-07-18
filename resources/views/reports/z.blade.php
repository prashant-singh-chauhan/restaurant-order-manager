<x-layouts.staff title="Z-Report" heading="Z-Report">
    <x-slot:nav>
        @include('partials.staff-nav')
    </x-slot:nav>

    <div class="flex flex-col gap-4">
        <form method="GET" action="{{ route('reports.z') }}" class="flex flex-wrap items-end gap-2">
            <label class="flex flex-col gap-1">
                <span class="text-sm">From</span>
                <input type="date" name="from" value="{{ $from }}" class="input input-sm">
            </label>
            <label class="flex flex-col gap-1">
                <span class="text-sm">To</span>
                <input type="date" name="to" value="{{ $to }}" class="input input-sm">
            </label>
            <button type="submit" class="btn btn-primary btn-sm">Run</button>
        </form>

        <div class="stats stats-vertical sm:stats-horizontal bg-base-200">
            <div class="stat">
                <div class="stat-title">Invoices</div>
                <div class="stat-value text-2xl">{{ $report['invoice_count'] }}</div>
            </div>
            <div class="stat">
                <div class="stat-title">Gross sales</div>
                <div class="stat-value text-2xl text-primary">₹{{ $report['gross_sales'] }}</div>
            </div>
            <div class="stat">
                <div class="stat-title">Tax collected</div>
                <div class="stat-value text-2xl">₹{{ $report['total_tax'] }}</div>
            </div>
            <div class="stat">
                <div class="stat-title">Voided items</div>
                <div class="stat-value text-2xl">{{ $report['voided_items'] }}</div>
            </div>
        </div>

        <div class="card bg-base-200">
            <div class="card-body">
                <h2 class="card-title text-base">By payment mode</h2>
                <table class="table table-sm">
                    <thead><tr><th>Mode</th><th class="text-right">Count</th><th class="text-right">Total</th></tr></thead>
                    <tbody>
                        @forelse ($report['by_mode'] as $mode => $row)
                            <tr>
                                <td class="capitalize">{{ $mode }}</td>
                                <td class="text-right">{{ $row['count'] }}</td>
                                <td class="text-right">₹{{ $row['total'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-center opacity-60">No paid invoices in range.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-layouts.staff>
