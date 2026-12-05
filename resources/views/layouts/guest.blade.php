{{-- Login, register and password pages: brand mark above a single card on the canvas. --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.partials.head')
    </head>
    <body class="min-h-screen">
        <div class="flex min-h-screen flex-col items-center px-4 py-10 sm:justify-center">
            <x-brand href="/" />

            <main class="card mt-8 w-full max-w-md">
                {{ $slot }}
            </main>

            <p class="mt-6 text-center text-xs text-ink-muted">Sistem informasi distribusi jagung · UD Prasetya</p>
        </div>
    </body>
</html>
