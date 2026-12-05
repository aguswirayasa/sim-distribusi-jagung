{{--
    Default paginator view ({{ $items->links() }}), restyled with the Cornlight tokens
    (Laravel's own view uses gray/indigo classes). Indonesian labels; compact on mobile.
--}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Navigasi halaman" class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-[13px] text-ink-muted tabular">
            @if ($paginator->firstItem())
                {{ $paginator->firstItem() }}–{{ $paginator->lastItem() }} dari {{ $paginator->total() }}
            @else
                {{ $paginator->count() }} data
            @endif
        </p>

        <ul class="flex flex-wrap items-center gap-1">
            <li>
                @if ($paginator->onFirstPage())
                    <span class="btn-ghost pointer-events-none opacity-40" aria-disabled="true" aria-label="Sebelumnya">
                        <x-lucide-chevron-left class="size-4" aria-hidden="true" />
                    </span>
                @else
                    <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="btn-ghost" aria-label="Sebelumnya">
                        <x-lucide-chevron-left class="size-4" aria-hidden="true" />
                    </a>
                @endif
            </li>

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li class="max-sm:hidden"><span class="px-2 text-ink-muted" aria-disabled="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <li><span aria-current="page" class="inline-flex size-[42px] items-center justify-center rounded-full bg-primary-soft font-bold text-ink tabular">{{ $page }}</span></li>
                        @else
                            <li class="max-sm:hidden"><a href="{{ $url }}" class="inline-flex size-[42px] items-center justify-center rounded-full text-ink hover:bg-surface-muted tabular" aria-label="Halaman {{ $page }}">{{ $page }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            <li>
                @if ($paginator->hasMorePages())
                    <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="btn-ghost" aria-label="Berikutnya">
                        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
                    </a>
                @else
                    <span class="btn-ghost pointer-events-none opacity-40" aria-disabled="true" aria-label="Berikutnya">
                        <x-lucide-chevron-right class="size-4" aria-hidden="true" />
                    </span>
                @endif
            </li>
        </ul>
    </nav>
@endif
