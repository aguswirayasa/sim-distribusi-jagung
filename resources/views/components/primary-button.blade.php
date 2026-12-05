{{-- Breeze compatibility: prefer <x-button variant="primary">. --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'btn-primary']) }}>
    {{ $slot }}
</button>
