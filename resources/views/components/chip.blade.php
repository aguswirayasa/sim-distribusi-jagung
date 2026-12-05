{{--
    From an enum (preferred):  <x-chip :status="$order->status" />
                               <x-chip :status="$order->status" :for="App\Enums\Role::Pembeli" />  (uses chipFor())
    From a label + class:      <x-chip label="DATA DEMO" chip="neutral" />   (chip: neutral|success|active|attention|danger)
    Or a slot:                 <x-chip chip="attention">3</x-chip>
    Every chip shows text, never colour alone.
--}}
@props(['status' => null, 'label' => null, 'chip' => null, 'for' => null])

@php
    if (is_object($status)) {
        $label ??= $status->label();
        $chip ??= ($for !== null && method_exists($status, 'chipFor')) ? $status->chipFor($for) : $status->chip();
    }
    $chip = $chip ?: 'chip-neutral';
    if (! str_starts_with($chip, 'chip-')) {
        $chip = 'chip-'.$chip;
    }
@endphp

<span {{ $attributes->class($chip) }}>{{ $label ?? $slot }}</span>
