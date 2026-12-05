@props(['status'])

@if ($status)
    <div {{ $attributes->merge(['class' => 'rounded-md border border-primary/20 bg-primary-soft px-4 py-3 text-sm text-primary']) }} role="status">
        {{ $status }}
    </div>
@endif
