{{--
    <x-button variant="primary|secondary|ghost|danger" icon="plus" href="...">Label</x-button>
    Pill, 42 px high. Renders <a> when href is given, otherwise <button> (type defaults to submit).
    At most ONE primary (lime) button per view.
--}}
@props(['variant' => 'secondary', 'href' => null, 'type' => 'submit', 'icon' => null])

@php
    $class = match ($variant) {
        'primary' => 'btn-primary',
        'ghost' => 'btn-ghost',
        'danger' => 'btn-danger',
        default => 'btn-secondary',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($class) }}>
        @if ($icon)<x-dynamic-component :component="'lucide-'.$icon" class="size-4 shrink-0" aria-hidden="true" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($class) }}>
        @if ($icon)<x-dynamic-component :component="'lucide-'.$icon" class="size-4 shrink-0" aria-hidden="true" />@endif
        {{ $slot }}
    </button>
@endif
