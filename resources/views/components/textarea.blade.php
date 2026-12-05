{{-- <x-textarea name="notes" label="Catatan" rows="3" /> --}}
@props([
    'name',
    'label' => null,
    'value' => null,
    'help' => null,
    'id' => null,
    'required' => false,
    'rows' => 3,
])

@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id ??= str_replace(['.', '[', ']'], ['_', '_', ''], $name);
    $messages = isset($errors) ? $errors->get($key) : [];
    $describedBy = $messages ? "{$id}-error" : ($help ? "{$id}-help" : null);
@endphp

<x-field :id="$id" :label="$label" :required="$required" :help="$help" :messages="$messages" {{ $attributes->only('class') }}>
    <textarea
        id="{{ $id }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @required($required)
        @if ($messages) aria-invalid="true" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->except('class')->class(['input h-auto! py-2.5', 'border-danger!' => $messages]) }}
    >{{ old($key, $value) }}</textarea>
</x-field>
