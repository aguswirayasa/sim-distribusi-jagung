{{--
    <x-stat label="Stok tersedia" value="42.500" unit="kg" hint="42,5 ton siap dijual" display />
    Only the first figure on a dashboard (available stock) uses `display` (48 px).
    Extra content (e.g. a <dl> breakdown) goes in the slot.
--}}
@props(['label', 'value', 'unit' => null, 'hint' => null, 'display' => false])

<div {{ $attributes->class('card min-w-0') }}>
    <p class="text-[13px] font-bold text-ink-muted">{{ $label }}</p>
    <p @class([
        'mt-2 font-bold tracking-tight tabular break-words',
        'text-[40px] leading-none sm:text-[48px]' => $display,
        'text-2xl leading-tight' => ! $display,
    ])>
        {{ $value }}@if ($unit) <span @class(['text-ink-muted', 'text-2xl' => $display, 'text-base' => ! $display])>{{ $unit }}</span>@endif
    </p>
    @if ($hint)
        <p class="mt-2 text-ink-muted tabular">{{ $hint }}</p>
    @endif
    {{ $slot }}
</div>
