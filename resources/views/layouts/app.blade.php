{{--
    App shell (DESIGN §4). Usage:
        <x-app-layout title="Kendaraan">
            <x-page-head title="Kendaraan" help="..." />
            ...
        </x-app-layout>
    Flash messages render automatically above the page content.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="min-h-screen">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-[60] focus:rounded-md focus:bg-surface focus:px-4 focus:py-2 focus:font-bold">Langsung ke konten</a>

        <div x-data="{ navOpen: false }" x-on:keydown.escape.window="navOpen = false" class="min-h-screen md:flex">
            {{-- Mobile top bar --}}
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-line bg-surface px-4 md:hidden">
                <x-brand :href="auth()->user()?->homeUrl()" :subtitle="false" />
                <div class="-mr-2 flex items-center gap-1">
                    <x-notification-bell />
                    <button
                        type="button"
                        class="btn-ghost"
                        x-on:click="navOpen = true"
                        x-bind:aria-expanded="navOpen"
                        aria-controls="app-sidebar"
                        aria-label="Buka menu"
                    >
                        <x-lucide-menu class="size-5" aria-hidden="true" />
                    </button>
                </div>
            </header>

            {{-- Drawer backdrop (mobile only) --}}
            <div
                x-show="navOpen"
                x-transition.opacity
                x-on:click="navOpen = false"
                class="fixed inset-0 z-40 bg-ink/40 md:hidden"
                style="display: none;"
                aria-hidden="true"
            ></div>

            <x-sidebar />

            <main id="main" class="min-w-0 flex-1 px-4 py-6 sm:px-6 md:px-8 md:py-8">
                <div class="mx-auto max-w-[1440px] space-y-6">
                    <x-flash />

                    @isset($header)
                        {{ $header }}
                    @endisset

                    {{ $slot }}
                </div>
            </main>
        </div>
    </body>
</html>
