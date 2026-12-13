<x-app-layout :title="$customer->name">
    <x-page-head :title="$customer->name" :help="$customer->business_name ?: 'Pelanggan perorangan'">
        @if ($customer->user_id)
            <x-chip label="Akun pembeli" chip="success" />
        @else
            <x-chip label="Dicatat admin" chip="neutral" />
        @endif

        <x-slot:actions>
            <x-button variant="ghost" icon="arrow-left" :href="route('admin.customers.index')">Semua pelanggan</x-button>
            <x-button icon="pencil" :href="route('admin.customers.edit', $customer)">Ubah</x-button>
            @if ($canDelete)
                <x-button type="button" variant="danger" icon="trash-2" x-data x-on:click="$dispatch('open-modal', 'delete-customer')">Hapus</x-button>
            @endif
        </x-slot:actions>
    </x-page-head>

    <div class="grid gap-4 lg:grid-cols-3">
        <x-card title="Data pelanggan" class="lg:col-span-2">
            <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2">
                <div>
                    <dt class="text-[13px] font-bold text-ink-muted">Nomor telepon</dt>
                    <dd class="mt-0.5">{{ $customer->phone }}</dd>
                </div>
                <div>
                    <dt class="text-[13px] font-bold text-ink-muted">Kabupaten</dt>
                    <dd class="mt-0.5">{{ $customer->regency }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-[13px] font-bold text-ink-muted">Alamat</dt>
                    <dd class="mt-0.5 whitespace-pre-line break-words">{{ $customer->address }}</dd>
                </div>
                <div>
                    <dt class="text-[13px] font-bold text-ink-muted">Akun login</dt>
                    <dd class="mt-0.5 break-all">{{ $customer->user?->email ?? 'Tidak ada' }}</dd>
                </div>
                <div>
                    <dt class="text-[13px] font-bold text-ink-muted">Terdaftar</dt>
                    <dd class="mt-0.5">{{ tanggal($customer->created_at) }}</dd>
                </div>
                @if ($customer->notes)
                    <div class="sm:col-span-2">
                        <dt class="text-[13px] font-bold text-ink-muted">Catatan admin</dt>
                        <dd class="mt-0.5 whitespace-pre-line break-words">{{ $customer->notes }}</dd>
                    </div>
                @endif
            </dl>
        </x-card>

        <x-stat label="Sisa tagihan" :value="rupiah($balance)" :hint="$unpaidOrders > 0 ? $unpaidOrders.' pesanan belum lunas' : 'Tidak ada tagihan terbuka.'">
            @if ($unpaidOrders > 0 && Route::has('admin.payments.index'))
                <p class="mt-2"><a href="{{ route('admin.payments.index') }}" class="text-sm font-bold text-primary hover:underline">Lihat di Pembayaran</a></p>
            @endif
            <p class="mt-4 border-t border-line pt-4 text-ink-muted tabular">{{ $orders->total() }} pesanan tercatat</p>
        </x-stat>
    </div>

    <x-card title="Riwayat pesanan" :padding="false">
        @if ($orders->isEmpty())
            <x-empty-state icon="clipboard-list" title="Belum ada pesanan">
                Pesanan pelanggan ini akan tampil di sini.
                <x-slot:action><x-button variant="ghost" :href="route('admin.customers.index')" icon="arrow-left">Semua pelanggan</x-button></x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Pesanan', 'Tanggal', 'Tujuan', ['label' => 'Jumlah', 'align' => 'right'], ['label' => 'Total', 'align' => 'right'], 'Status']">
                @foreach ($orders as $order)
                    <tr>
                        <td class="font-bold">
                            @if (Route::has('admin.orders.show'))
                                <a href="{{ route('admin.orders.show', $order) }}" class="text-primary hover:underline">{{ $order->code }}</a>
                            @else
                                {{ $order->code }}
                            @endif
                        </td>
                        <td>{{ tanggal($order->created_at) }}</td>
                        <td>{{ $order->destination_regency }}</td>
                        <td class="text-right">{{ kg($order->qty_kg) }}</td>
                        <td class="text-right">{{ rupiah($order->total_amount) }}</td>
                        <td><x-chip :status="$order->status" /></td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($orders->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $orders->links() }}</div>
            @endif
        @endif
    </x-card>

    @if ($canDelete)
        <x-modal name="delete-customer" title="Hapus pelanggan?" max-width="md" focusable>
            <p>Data {{ $customer->name }} akan dihapus permanen.</p>
            @if ($customer->user_id)
                <p class="mt-2">Akun login pembeli ({{ $customer->user?->email }}) juga ikut dihapus.</p>
            @endif
            <form id="delete-customer-form" method="POST" action="{{ route('admin.customers.destroy', $customer) }}" class="hidden">
                @csrf
                @method('DELETE')
            </form>
            <x-slot:footer>
                <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
                <x-button variant="danger" form="delete-customer-form">Ya, hapus</x-button>
            </x-slot:footer>
        </x-modal>
    @else
        <p class="text-[13px] text-ink-muted">Pelanggan yang sudah punya pesanan tidak dapat dihapus, agar riwayat pesanan tetap utuh.</p>
    @endif
</x-app-layout>
