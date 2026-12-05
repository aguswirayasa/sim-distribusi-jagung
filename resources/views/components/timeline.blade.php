{{--
    Delivery progress: Dijadwalkan → Dalam Pengiriman → Selesai.
    <x-timeline :steps="[
        ['label' => 'Dijadwalkan', 'time' => waktu($s->created_at), 'state' => 'done'],
        ['label' => 'Dalam pengiriman', 'time' => waktu($s->departed_at), 'meta' => $s->vehicle->plate_number, 'state' => 'current'],
        ['label' => 'Selesai', 'state' => 'upcoming'],
    ]" />
    state: done | current | upcoming. An upcoming step without a time shows "Belum".
--}}
@props(['steps' => []])

@php
    $columns = match (count($steps)) {
        2 => 'sm:grid-cols-2',
        4 => 'sm:grid-cols-4',
        default => 'sm:grid-cols-3',
    };
    $states = [
        'done' => ['border-primary/20 bg-primary-soft', 'circle-check', 'text-primary', 'selesai'],
        'current' => ['border-accent/60 bg-accent-soft', 'circle-dot', 'text-ink', 'tahap saat ini'],
        'upcoming' => ['border-line bg-surface-muted text-ink-muted', 'circle', 'text-ink-muted', 'belum'],
    ];
@endphp

<ol {{ $attributes->class("grid gap-3 {$columns}") }}>
    @foreach ($steps as $step)
        @php([$box, $icon, $iconColor, $srState] = $states[$step['state'] ?? 'upcoming'] ?? $states['upcoming'])
        <li @class(['rounded-md border p-4', $box]) @if (($step['state'] ?? null) === 'current') aria-current="step" @endif>
            <p class="flex items-center gap-2 font-bold">
                <x-dynamic-component :component="'lucide-'.$icon" class="size-4 shrink-0 {{ $iconColor }}" aria-hidden="true" />
                {{ $step['label'] }}
                <span class="sr-only">({{ $srState }})</span>
            </p>
            <p class="mt-1 text-xs text-ink-muted tabular">
                {{ $step['time'] ?? 'Belum' }}@isset($step['meta']) · {{ $step['meta'] }}@endisset
            </p>
        </li>
    @endforeach
</ol>
