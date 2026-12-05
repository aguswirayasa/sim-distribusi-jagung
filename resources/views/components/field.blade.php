{{--
    Internal wrapper used by <x-input>, <x-select> and <x-textarea>: label above,
    help or error text below. Not meant to be used directly.
--}}
@props(['id', 'label' => null, 'required' => false, 'help' => null, 'messages' => []])

<div {{ $attributes }}>
    @if ($label)
        <label for="{{ $id }}" class="label">
            {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if ($messages)
        @foreach ($messages as $message)
            <p id="{{ $id }}-error" class="mt-1.5 text-[13px] text-danger">{{ $message }}</p>
        @endforeach
    @elseif ($help)
        <p id="{{ $id }}-help" class="mt-1.5 text-[13px] text-ink-muted">{{ $help }}</p>
    @endif
</div>
