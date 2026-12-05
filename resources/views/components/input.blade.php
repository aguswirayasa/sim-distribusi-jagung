{{--
    <x-input name="qty_kg" label="Jumlah" type="number" suffix="kg" help="..." required />
    The value comes from old() first. `class` goes on the wrapper; every other
    attribute goes on the <input>. Errors are read from $errors by name
    (items[0][qty] → items.0.qty).
--}}
@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'help' => null,
    'id' => null,
    'required' => false,
    'suffix' => null,
])

@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id ??= str_replace(['.', '[', ']'], ['_', '_', ''], $name);
    $messages = isset($errors) ? $errors->get($key) : [];
    $value = $type === 'password' ? null : old($key, $value);
    $describedBy = $messages ? "{$id}-error" : ($help ? "{$id}-help" : null);
@endphp

<x-field :id="$id" :label="$label" :required="$required" :help="$help" :messages="$messages" {{ $attributes->only('class') }}>
    <div class="relative">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if (! is_null($value)) value="{{ $value }}" @endif
            @required($required)
            @if ($messages) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class')->class(['input', 'border-danger!' => $messages, 'pr-12' => $suffix]) }}
        >
        @if ($suffix)
            <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-ink-muted">{{ $suffix }}</span>
        @endif
    </div>
</x-field>
