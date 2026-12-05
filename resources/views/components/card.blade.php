{{--
    <x-card title="Pesanan terbaru">
        <x-slot:actions><x-button variant="ghost" href="...">Lihat semua</x-button></x-slot:actions>
        ...
    </x-card>
    :padding="false" removes the 24 px padding (for edge-to-edge tables).
--}}
@props(['title' => null, 'padding' => true])

<section {{ $attributes->class(['card min-w-0', 'p-0! overflow-hidden' => ! $padding]) }}>
    @if ($title || isset($actions))
        <div @class([
            'flex flex-wrap items-center justify-between gap-3',
            'mb-4' => $padding,
            'px-6 pt-5 pb-4' => ! $padding,
        ])>
            @if ($title)
                <h2 class="text-lg font-bold">{{ $title }}</h2>
            @endif
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif

    {{ $slot }}
</section>
