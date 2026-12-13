{{-- Brand mark (DESIGN §6): an ear of corn in its husk on a forest square, then the name.
     public/images/logo-mark.svg is the same drawing in hex for the favicon and PDFs; keep them in sync. --}}
@props(['href' => null, 'subtitle' => true])

@php($tag = $href ? 'a' : 'div')

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class('flex items-center gap-3') }} data-brand>
    <svg class="size-10 shrink-0" viewBox="0 0 48 48" aria-hidden="true">
        <rect width="48" height="48" rx="12" class="fill-primary"/>
        <g class="fill-maize">
        <rect x="22.30" y="6.20" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="9.95" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="13.70" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="17.45" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="21.20" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="24.95" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="28.70" width="3.4" height="3.1" rx="1.4"/>
        <rect x="22.30" y="32.45" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="8.10" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="11.85" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="15.60" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="19.35" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="23.10" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="26.85" width="3.4" height="3.1" rx="1.4"/>
        <rect x="18.40" y="30.60" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="8.10" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="11.85" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="15.60" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="19.35" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="23.10" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="26.85" width="3.4" height="3.1" rx="1.4"/>
        <rect x="26.20" y="30.60" width="3.4" height="3.1" rx="1.4"/>
        <rect x="15.10" y="12.50" width="3.0" height="3.1" rx="1.4"/>
        <rect x="15.10" y="16.25" width="3.0" height="3.1" rx="1.4"/>
        <rect x="15.10" y="20.00" width="3.0" height="3.1" rx="1.4"/>
        <rect x="15.10" y="23.75" width="3.0" height="3.1" rx="1.4"/>
        <rect x="15.10" y="27.50" width="3.0" height="3.1" rx="1.4"/>
        <rect x="29.90" y="12.50" width="3.0" height="3.1" rx="1.4"/>
        <rect x="29.90" y="16.25" width="3.0" height="3.1" rx="1.4"/>
        <rect x="29.90" y="20.00" width="3.0" height="3.1" rx="1.4"/>
        <rect x="29.90" y="23.75" width="3.0" height="3.1" rx="1.4"/>
        <rect x="29.90" y="27.50" width="3.0" height="3.1" rx="1.4"/>
        </g>
        <g class="fill-accent stroke-primary" stroke-width="1.6" stroke-linejoin="round">
            <path d="M23 43.5C14.5 41 9.5 33 10.5 20.5c3.6 6.4 8.4 11.6 13.5 15z"/>
            <path d="M23 43.5c10-1.2 16.8-8.6 17.5-21.5-5 7.4-10.8 12.3-17.5 14.2z"/>
        </g>
    </svg>
    <span class="min-w-0 leading-tight">
        <span class="block text-base font-bold tracking-tight text-ink">UD Prasetya</span>
        @if ($subtitle)
            <span class="block text-xs text-ink-muted">Distribusi jagung</span>
        @endif
    </span>
</{{ $tag }}>
