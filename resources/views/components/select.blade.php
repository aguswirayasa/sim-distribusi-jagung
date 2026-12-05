{{--
    <x-select name="regency" label="Kabupaten tujuan" :options="['bangli' => 'Bangli']" placeholder="Pilih kabupaten" />
    `options` is value => label. Without options, put <option> tags in the slot.
--}}
@props([
    'name',
    'label' => null,
    'options' => [],
    'value' => null,
    'placeholder' => null,
    'help' => null,
    'id' => null,
    'required' => false,
])

@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id ??= str_replace(['.', '[', ']'], ['_', '_', ''], $name);
    $messages = isset($errors) ? $errors->get($key) : [];
    $selected = old($key, $value instanceof \BackedEnum ? $value->value : $value);
    $describedBy = $messages ? "{$id}-error" : ($help ? "{$id}-help" : null);
@endphp

<x-field :id="$id" :label="$label" :required="$required" :help="$help" :messages="$messages" {{ $attributes->only('class') }}>
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @required($required)
        @if ($messages) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except('class')->class(['input pr-10', 'border-danger!' => $messages]) }}
    >
        @if ($placeholder)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $optionValue === (string) $selected)>{{ $optionLabel }}</option>
        @endforeach
        {{ $slot }}
    </select>
</x-field>
