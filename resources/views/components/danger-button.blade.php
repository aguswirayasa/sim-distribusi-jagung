{{-- Breeze compatibility: prefer <x-button variant="danger">. --}}
<button {{ $attributes->merge(['type' => 'submit', 'class' => 'btn-danger']) }}>
    {{ $slot }}
</button>
