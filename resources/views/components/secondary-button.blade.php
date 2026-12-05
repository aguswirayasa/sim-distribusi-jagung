{{-- Breeze compatibility: prefer <x-button>. --}}
<button {{ $attributes->merge(['type' => 'button', 'class' => 'btn-secondary']) }}>
    {{ $slot }}
</button>
