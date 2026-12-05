{{-- Breeze compatibility: prefer <x-input>, which adds the label and error text. --}}
@props(['disabled' => false])

<input @disabled($disabled) {{ $attributes->merge(['class' => 'input']) }}>
