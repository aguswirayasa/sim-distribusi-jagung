{{--
    A-10 Laporan. Every figure comes from $report = ReportService::report($period);
    the PDF and Excel links carry the same period, so they show the same numbers.
--}}
@php
    $period = $report['period'];
    $tabs = App\Http\Controllers\Admin\ReportController::TABS;
@endphp

<x-app-layout title="Laporan">
    <x-page-head title="Laporan" help="Pesanan, distribusi, dan pembayaran dalam satu periode.">
        <x-slot:actions>
            <x-button icon="file-down" :href="route('admin.reports.pdf', $period->query())">Unduh PDF</x-button>
            @if (Route::has('admin.reports.excel'))
                <x-button icon="file-spreadsheet" :href="route('admin.reports.excel', $period->query())">Unduh Excel</x-button>
            @endif
        </x-slot:actions>
    </x-page-head>

    <x-card>
        <form
            method="GET"
            action="{{ route('admin.reports.index') }}"
            class="flex flex-wrap items-end gap-3"
            x-data="{ preset: @js($period->preset) }"
        >
            <input type="hidden" name="tab" value="{{ $tab }}">
            <x-select name="periode" label="Periode" :options="App\Support\ReportPeriod::PRESETS" :value="$period->preset" x-model="preset" class="w-full sm:w-48" />
            <div class="contents" x-show="preset === 'kustom'" @if ($period->preset !== 'kustom') style="display: none" @endif>
                <x-input name="dari" label="Dari" type="date" :value="$period->from->toDateString()" class="w-full sm:w-44" x-bind:disabled="preset !== 'kustom'" />
                <x-input name="sampai" label="Sampai" type="date" :value="$period->to->toDateString()" class="w-full sm:w-44" x-bind:disabled="preset !== 'kustom'" />
            </div>
            <x-button icon="funnel">Tampilkan</x-button>
        </form>

        <p class="mt-4 text-ink-muted">
            Periode <b class="text-ink tabular">{{ $period->label() }}</b> ({{ $period->days() }} hari, WITA).
            Distribusi dihitung dari tanggal berangkat, pembayaran dari tanggal bayar.
        </p>

        @if ($filterInvalid)
            <x-flash type="warning" message="Periode tidak valid (tanggal salah atau lebih dari 366 hari), jadi yang tampil bulan ini." class="mt-4" />
        @endif
    </x-card>

    <nav aria-label="Bagian laporan" class="-mx-4 overflow-x-auto px-4 sm:mx-0 sm:px-0">
        <ul class="flex gap-2 pb-1">
            @foreach ($tabs as $key => $label)
                <li class="shrink-0">
                    <a
                        href="{{ route('admin.reports.index', [...$period->query(), 'tab' => $key]) }}"
                        @class([
                            'inline-flex min-h-[38px] items-center gap-2 rounded-full border px-4 text-sm font-bold whitespace-nowrap',
                            'border-primary/20 bg-primary-soft text-ink' => $tab === $key,
                            'border-line bg-surface text-ink-muted hover:bg-surface-muted hover:text-ink' => $tab !== $key,
                        ])
                        @if ($tab === $key) aria-current="page" @endif
                    >{{ $label }}</a>
                </li>
            @endforeach
        </ul>
    </nav>

    @include('admin.reports.partials.'.$tab, ['report' => $report])
</x-app-layout>
