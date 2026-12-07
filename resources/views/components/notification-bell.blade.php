{{--
    In-app notification bell (B-08): links to the signed-in user's
    notification list and shows the unread count.
        <x-notification-bell />
    Renders nothing for a guest or before the notification routes exist.
    The count query runs once per request, however many bells a page has.
--}}
@php
    $user = auth()->user();
    $route = $user ? ($user->isAdmin() ? 'admin' : 'buyer').'.notifications.index' : null;
@endphp

@if ($route && Route::has($route))
    @php($unread = once(fn () => $user->unreadNotifications()->count()))
    <a
        href="{{ route($route) }}"
        {{ $attributes->class(['btn-ghost relative text-ink-muted hover:text-ink', 'text-ink!' => request()->routeIs('*.notifications.*')]) }}
        aria-label="Notifikasi{{ $unread ? ", {$unread} belum dibaca" : '' }}"
        @if (request()->routeIs('*.notifications.*')) aria-current="page" @endif
    >
        <x-lucide-bell class="size-5" aria-hidden="true" />
        @if ($unread)
            <span class="absolute -top-0.5 -right-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full border border-surface bg-maize px-1 text-[11px] leading-none font-bold text-ink tabular" aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
        @endif
    </a>
@endif
