{{--
    <x-checkbox name="is_active" label="Aktif" help="Hanya kendaraan aktif yang bisa dijadwalkan." :checked="$vehicle->is_active" />

    One checkbox with its label beside it, help or error text below (the same parts as <x-input>).
    - Checked state: old() first, then :checked. "1", "true", "on" and true count as checked.
    - A hidden input posts `unchecked` ("0" by default) when the box is off, so the field is
      always present; pass :unchecked="false" to leave it out.
    - `class` goes on the wrapper; every other attribute goes on the <input>.
    - Focus ring: the global :focus-visible outline (DESIGN §1 `focus`).
--}}
@props([
    'name',
    'label',
    'help' => null,
    'checked' => false,
    'value' => '1',
    'unchecked' => '0',
    'id' => null,
])

@php
    $key = trim(str_replace(['[', ']'], ['.', ''], $name), '.');
    $id ??= str_replace(['.', '[', ']'], ['_', '_', ''], $name);
    $messages = isset($errors) ? $errors->get($key) : [];
    $isChecked = filter_var(old($key, $checked), FILTER_VALIDATE_BOOL);
    $describedBy = $messages ? "{$id}-error" : ($help ? "{$id}-help" : null);
@endphp

<div {{ $attributes->only('class') }}>
    @if ($unchecked !== false)
        <input type="hidden" name="{{ $name }}" value="{{ $unchecked }}">
    @endif
    <label for="{{ $id }}" class="flex min-h-[42px] cursor-pointer items-center gap-3">
        <input
            id="{{ $id }}"
            name="{{ $name }}"
            type="checkbox"
            value="{{ $value }}"
            @checked($isChecked)
            @if ($messages) aria-invalid="true" @endif
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            {{ $attributes->except('class')->class(['size-5 shrink-0 rounded-sm border-line text-primary focus:ring-focus/30', 'border-danger!' => $messages]) }}
        >
        <span class="font-bold">{{ $label }}</span>
    </label>
    @if ($messages)
        @foreach ($messages as $message)
            <p id="{{ $id }}-error" class="mt-1 pl-8 text-[13px] text-danger">{{ $message }}</p>
        @endforeach
    @elseif ($help)
        <p id="{{ $id }}-help" class="mt-1 pl-8 text-[13px] text-ink-muted">{{ $help }}</p>
    @endif
</div>
