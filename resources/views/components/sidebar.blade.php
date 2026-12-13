{{--
    Rendered by App\View\Components\Sidebar. Desktop: fixed 232 px white column.
    Mobile: an off-canvas drawer controlled by `navOpen` from the app layout.
--}}
<div class="md:w-[232px] md:shrink-0 md:border-r md:border-line md:bg-surface">
<aside
    id="app-sidebar"
    aria-label="Navigasi"
    class="fixed inset-y-0 left-0 z-50 flex w-[232px] shrink-0 flex-col bg-surface transition-[translate,visibility] duration-200 max-md:invisible max-md:-translate-x-full max-md:border-r max-md:border-line md:sticky md:top-0 md:h-screen"
    x-bind:class="navOpen && 'max-md:visible! max-md:translate-x-0! shadow-overlay'"
>
    <div class="flex items-center justify-between gap-2 px-5 pt-6">
        <x-brand :href="$user?->homeUrl()" />
        <div class="-mr-2 flex shrink-0 items-center">
            {{-- Desktop only: on phones the bell sits in the top bar. --}}
            <x-notification-bell class="max-md:hidden" />
            <button type="button" class="btn-ghost md:hidden" x-on:click="navOpen = false" aria-label="Tutup menu">
                <x-lucide-x class="size-5" aria-hidden="true" />
            </button>
        </div>
    </div>

    <nav class="mt-6 flex flex-1 flex-col gap-1.5 overflow-y-auto px-3 text-sm font-bold text-ink-muted" aria-label="Navigasi utama">
        @foreach ($items as $item)
            <a
                href="{{ $item['url'] }}"
                @class([
                    'flex min-h-[42px] items-center gap-3 rounded-md px-3 transition-colors',
                    'bg-primary-soft text-ink' => $item['active'],
                    'hover:bg-surface-muted hover:text-ink' => ! $item['active'],
                ])
                @if ($item['active']) aria-current="page" @endif
            >
                <x-dynamic-component :component="'lucide-'.$item['icon']" @class(['size-4 shrink-0', 'text-primary' => $item['active']]) aria-hidden="true" />
                <span class="min-w-0 flex-1 truncate">{{ $item['label'] }}</span>
                @if ($item['badge'])
                    <span class="chip-attention">{{ $item['badge'] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    @if ($user)
        <div class="border-t border-line p-3">
            <div class="flex items-center gap-3 px-2 py-2">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-surface-muted font-bold text-ink" aria-hidden="true">
                    {{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}
                </span>
                <div class="min-w-0">
                    <p class="truncate font-bold">{{ $user->name }}</p>
                    <p class="truncate text-xs text-ink-muted">{{ $user->role->label() }}</p>
                </div>
            </div>
            <div class="mt-1 flex flex-col gap-1 text-sm font-bold text-ink-muted">
                <a href="{{ route('profile.edit') }}" @class([
                    'flex min-h-[42px] items-center gap-3 rounded-md px-3',
                    'bg-primary-soft text-ink' => request()->routeIs('profile.*'),
                    'hover:bg-surface-muted hover:text-ink' => ! request()->routeIs('profile.*'),
                ]) @if (request()->routeIs('profile.*')) aria-current="page" @endif>
                    <x-lucide-circle-user class="size-4 shrink-0" aria-hidden="true" />
                    Profil
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex min-h-[42px] w-full items-center gap-3 rounded-md px-3 hover:bg-surface-muted hover:text-ink">
                        <x-lucide-log-out class="size-4 shrink-0" aria-hidden="true" />
                        Keluar
                    </button>
                </form>
            </div>
        </div>
    @endif
</aside>
</div>
