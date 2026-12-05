{{--
    Flash messages. The app layout already renders <x-flash /> at the top of every page,
    showing session keys success / error / warning / info:
        return redirect()->route(...)->with('success', 'Kendaraan disimpan.');
    It can also be used inline: <x-flash type="warning" message="Stok menipis." />
    (Breeze's own `status` key is left to the auth/profile views.)
--}}
@props(['type' => null, 'message' => null])

@php
    $styles = [
        'success' => ['border-primary/20 bg-primary-soft', 'text-primary', 'circle-check'],
        'error' => ['border-danger/30 bg-danger-soft', 'text-danger', 'circle-alert'],
        'warning' => ['border-warning/30 bg-maize-soft', 'text-warning', 'triangle-alert'],
        'info' => ['border-line bg-surface-muted', 'text-ink-muted', 'info'],
    ];
    $messages = $message !== null
        ? [$type ?? 'info' => $message]
        : collect(array_keys($styles))->filter(fn ($key) => session()->has($key))->mapWithKeys(fn ($key) => [$key => session($key)])->all();
@endphp

@foreach ($messages as $key => $text)
    @php([$box, $iconColor, $icon] = $styles[$key] ?? $styles['info'])
    <div
        x-data="{ show: true }"
        x-show="show"
        role="{{ $key === 'error' ? 'alert' : 'status' }}"
        {{ $attributes->class("flex items-start gap-3 rounded-md border px-4 py-3 text-ink {$box}") }}
    >
        <x-dynamic-component :component="'lucide-'.$icon" class="mt-0.5 size-4 shrink-0 {{ $iconColor }}" aria-hidden="true" />
        <p class="min-w-0 flex-1">{{ $text }}</p>
        <button type="button" class="-m-1 rounded-sm p-1 text-ink-muted hover:text-ink" x-on:click="show = false" aria-label="Tutup pesan">
            <x-lucide-x class="size-4" aria-hidden="true" />
        </button>
    </div>
@endforeach
