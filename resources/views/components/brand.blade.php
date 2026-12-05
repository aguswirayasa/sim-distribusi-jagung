{{-- Brand mark (DESIGN §6): forest square with three lime bars, then the name. --}}
@props(['href' => null, 'subtitle' => true])

@php($tag = $href ? 'a' : 'div')

<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->class('flex items-center gap-3') }}>
    <span class="flex size-10 shrink-0 items-end justify-center gap-[3px] rounded-[10px] bg-primary p-2" aria-hidden="true">
        <span class="block h-[7px] w-1 rounded-t-sm bg-accent"></span>
        <span class="block h-[14px] w-1 rounded-t-sm bg-accent"></span>
        <span class="block h-[10px] w-1 rounded-t-sm bg-accent"></span>
    </span>
    <span class="min-w-0 leading-tight">
        <span class="block text-base font-bold tracking-tight text-ink">UD Prasetya</span>
        @if ($subtitle)
            <span class="block text-xs text-ink-muted">Distribusi jagung</span>
        @endif
    </span>
</{{ $tag }}>
