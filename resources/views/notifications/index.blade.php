{{-- B-08 Notifikasi, for both roles ($area is "admin" or "buyer"). --}}
<x-app-layout title="Notifikasi">
    <x-page-head title="Notifikasi" :help="$unread ? $unread.' belum dibaca.' : 'Semua notifikasi sudah dibaca.'">
        @if ($unread)
            <x-slot:actions>
                <form method="POST" action="{{ route($area.'.notifications.read-all') }}">
                    @csrf
                    <x-button icon="check-check">Tandai semua sudah dibaca</x-button>
                </form>
            </x-slot:actions>
        @endif
    </x-page-head>

    <x-card :padding="false">
        @if ($notifications->isEmpty())
            <x-empty-state icon="bell" title="Belum ada notifikasi">
                {{ $area === 'admin' ? 'Pesanan baru dan respons pembeli akan muncul di sini.' : 'Penawaran harga dan kabar pesanan Anda akan muncul di sini.' }}
                <x-slot:action><x-button :href="route($area.'.orders.index')" icon="clipboard-list">{{ $area === 'admin' ? 'Lihat pesanan' : 'Lihat pesanan saya' }}</x-button></x-slot:action>
            </x-empty-state>
        @else
            <ul class="divide-y divide-line">
                @foreach ($notifications as $notification)
                    @php($unreadRow = $notification->read_at === null)
                    <li @class(['bg-accent-soft/40' => $unreadRow])>
                        <form method="POST" action="{{ route($area.'.notifications.read', $notification->id) }}">
                            @csrf
                            <button type="submit" class="flex w-full items-start gap-3 px-6 py-4 text-left hover:bg-surface-muted">
                                <span @class([
                                    'mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full',
                                    'bg-maize-soft text-warning' => $unreadRow,
                                    'bg-surface-muted text-ink-muted' => ! $unreadRow,
                                ]) aria-hidden="true">
                                    <x-dynamic-component :component="'lucide-'.($notification->data['icon'] ?? 'bell')" class="size-4" />
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="flex flex-wrap items-center gap-2">
                                        <span class="font-bold">{{ $notification->data['title'] ?? 'Notifikasi' }}</span>
                                        @if ($unreadRow)
                                            <x-chip label="Baru" chip="attention" />
                                        @endif
                                    </span>
                                    <span class="mt-0.5 block break-words text-ink-muted">{{ $notification->data['body'] ?? '' }}</span>
                                    <span class="mt-1 block text-xs text-ink-muted tabular">{{ waktu($notification->created_at) }}</span>
                                </span>
                                <x-lucide-chevron-right class="mt-2 size-4 shrink-0 text-ink-muted" aria-hidden="true" />
                            </button>
                        </form>
                    </li>
                @endforeach
            </ul>

            @if ($notifications->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $notifications->links() }}</div>
            @endif
        @endif
    </x-card>
</x-app-layout>
