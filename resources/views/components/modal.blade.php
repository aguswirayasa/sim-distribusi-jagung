{{--
    Alpine dialog. Open with $dispatch('open-modal', 'name'); close with
    $dispatch('close-modal', 'name'), or $dispatch('close') from inside.
    Use it to confirm rejecting an offer, cancelling an order, changing a shipment status.

    <x-modal name="confirm-cancel" title="Batalkan pesanan?" max-width="md" focusable>
        <p>...</p>
        <x-slot:footer>
            <x-button type="button" x-on:click="$dispatch('close')">Kembali</x-button>
            <x-button variant="danger" form="cancel-form">Ya, batalkan</x-button>
        </x-slot:footer>
    </x-modal>
--}}
@props([
    'name',
    'show' => false,
    'maxWidth' => '2xl',
    'title' => null,
])

@php
$maxWidth = [
    'sm' => 'sm:max-w-sm',
    'md' => 'sm:max-w-md',
    'lg' => 'sm:max-w-lg',
    'xl' => 'sm:max-w-xl',
    '2xl' => 'sm:max-w-2xl',
][$maxWidth];
$titleId = 'modal-'.\Illuminate\Support\Str::slug($name).'-title';
@endphp

<div
    x-data="{
        show: @js($show),
        focusables() {
            let selector = 'a, button, input:not([type=\'hidden\']), textarea, select, details, [tabindex]:not([tabindex=\'-1\'])'
            return [...$el.querySelectorAll(selector)].filter(el => ! el.hasAttribute('disabled'))
        },
        firstFocusable() { return this.focusables()[0] },
        lastFocusable() { return this.focusables().slice(-1)[0] },
        nextFocusable() { return this.focusables()[this.nextFocusableIndex()] || this.firstFocusable() },
        prevFocusable() { return this.focusables()[this.prevFocusableIndex()] || this.lastFocusable() },
        nextFocusableIndex() { return (this.focusables().indexOf(document.activeElement) + 1) % (this.focusables().length + 1) },
        prevFocusableIndex() { return Math.max(0, this.focusables().indexOf(document.activeElement)) -1 },
    }"
    x-init="$watch('show', value => {
        if (value) {
            document.body.classList.add('overflow-y-hidden');
            {{ $attributes->has('focusable') ? 'setTimeout(() => firstFocusable().focus(), 100)' : '' }}
        } else {
            document.body.classList.remove('overflow-y-hidden');
        }
    })"
    x-on:open-modal.window="$event.detail == '{{ $name }}' ? show = true : null"
    x-on:close-modal.window="$event.detail == '{{ $name }}' ? show = false : null"
    x-on:close.stop="show = false"
    x-on:keydown.escape.window="show = false"
    x-on:keydown.tab.prevent="$event.shiftKey || nextFocusable().focus()"
    x-on:keydown.shift.tab.prevent="prevFocusable().focus()"
    x-show="show"
    class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0"
    style="display: {{ $show ? 'block' : 'none' }};"
>
    <div
        x-show="show"
        class="fixed inset-0 transform transition-all"
        x-on:click="show = false"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0"
        x-transition:enter-end="opacity-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
    >
        <div class="absolute inset-0 bg-ink/40"></div>
    </div>

    <div
        x-show="show"
        role="dialog"
        aria-modal="true"
        @if ($title) aria-labelledby="{{ $titleId }}" @endif
        class="relative mb-6 transform overflow-hidden rounded-lg border border-line bg-surface shadow-overlay transition-all sm:mx-auto sm:mt-16 sm:w-full {{ $maxWidth }}"
        x-transition:enter="ease-out duration-200"
        x-transition:enter-start="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave="ease-in duration-150"
        x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
        x-transition:leave-end="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
    >
        @if ($title)
            <div class="px-6 pt-6">
                <h2 id="{{ $titleId }}" class="text-lg font-bold">{{ $title }}</h2>
            </div>
            <div class="px-6 pt-2 pb-6 text-ink-muted">{{ $slot }}</div>
        @else
            {{ $slot }}
        @endif

        @isset($footer)
            <div class="flex flex-wrap justify-end gap-2 border-t border-line bg-surface-muted px-6 py-4">{{ $footer }}</div>
        @endisset
    </div>
</div>
