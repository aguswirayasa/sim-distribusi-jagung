{{--
    <x-page-head title="Kendaraan" help="Armada yang dipakai untuk mengirim jagung.">
        <x-slot:actions><x-button variant="primary" icon="plus" href="...">Tambah kendaraan</x-button></x-slot:actions>
    </x-page-head>
    The default slot renders above the title (e.g. a DATA DEMO chip).
--}}
@props(['title', 'help' => null])

<div {{ $attributes->class('flex flex-wrap items-end justify-between gap-4') }}>
    <div class="min-w-0">
        @if ($slot->isNotEmpty())
            <div class="mb-3">{{ $slot }}</div>
        @endif
        <h1 class="text-[28px] font-bold leading-tight tracking-tight sm:text-[32px]">{{ $title }}</h1>
        @if ($help)
            <p class="mt-1 text-ink-muted">{{ $help }}</p>
        @endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap gap-2">{{ $actions }}</div>
    @endisset
</div>
