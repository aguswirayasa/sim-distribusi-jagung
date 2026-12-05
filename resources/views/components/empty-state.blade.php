{{--
    <x-empty-state icon="truck" title="Belum ada pengiriman">
        Jadwalkan pengiriman dari pesanan yang sudah disetujui.
        <x-slot:action><x-button href="...">Lihat pesanan</x-button></x-slot:action>
    </x-empty-state>
    A short sentence and one action. Never a fake chart.
--}}
@props(['icon' => 'inbox', 'title' => null])

<div {{ $attributes->class('flex flex-col items-center gap-3 px-6 py-10 text-center') }}>
    <span class="flex size-12 items-center justify-center rounded-full bg-surface-muted text-ink-muted" aria-hidden="true">
        <x-dynamic-component :component="'lucide-'.$icon" class="size-5" />
    </span>
    @if ($title)
        <p class="text-base font-bold">{{ $title }}</p>
    @endif
    @if ($slot->isNotEmpty())
        <p class="max-w-sm text-ink-muted">{{ $slot }}</p>
    @endif
    @isset($action)
        <div class="mt-1">{{ $action }}</div>
    @endisset
</div>
