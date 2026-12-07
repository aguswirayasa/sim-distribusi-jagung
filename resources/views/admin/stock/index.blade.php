<x-app-layout title="Persediaan">
    <x-page-head title="Persediaan" help="Stok jagung di gudang, yang sudah dialokasikan ke pesanan, dan riwayat pergerakannya.">
        <x-slot:actions>
            <x-button type="button" icon="sliders-horizontal" x-data x-on:click="$dispatch('open-modal', 'stock-adjustment')">Penyesuaian</x-button>
            <x-button type="button" variant="primary" icon="plus" x-data x-on:click="$dispatch('open-modal', 'stock-in')">Catat stok masuk</x-button>
        </x-slot:actions>
    </x-page-head>

    <section class="grid gap-4 lg:grid-cols-3" aria-label="Ringkasan stok">
        <x-stat label="Stok tersedia" :value="format_id_number($summary['available'])" unit="kg" :hint="ton($summary['available']).' siap dijual'" display>
            @if ($isLow)
                <p class="mt-3 flex flex-wrap items-center gap-2">
                    <x-chip label="Stok menipis" chip="attention" />
                    <span class="text-[13px] text-ink-muted tabular">Di bawah batas {{ kg($lowStockKg) }}</span>
                </p>
            @endif
        </x-stat>
        <x-stat label="Di gudang" :value="format_id_number($summary['on_hand'])" unit="kg" hint="Semua stok masuk dikurangi stok keluar, termasuk penyesuaian." />
        <x-stat label="Dialokasikan" :value="format_id_number($summary['allocated'])" unit="kg" hint="Pesanan disetujui atau dijadwalkan yang belum berangkat." />
    </section>

    <x-card title="Riwayat stok" :padding="false">
        <form method="GET" action="{{ route('admin.stock.index') }}" class="flex flex-wrap items-end gap-3 px-6 pb-4">
            <x-select name="jenis" label="Jenis" :options="$types" :value="$filters['jenis'] ?? null" placeholder="Semua jenis" class="w-full sm:w-44" />
            <x-input name="dari" label="Dari tanggal" type="date" :value="$filters['dari'] ?? null" class="w-full sm:w-44" />
            <x-input name="sampai" label="Sampai tanggal" type="date" :value="$filters['sampai'] ?? null" class="w-full sm:w-44" />
            <div class="flex gap-2">
                <x-button icon="funnel">Terapkan</x-button>
                @if (array_filter(array_intersect_key($filters, array_flip(['jenis', 'dari', 'sampai']))) || $filterInvalid)
                    <x-button variant="ghost" :href="route('admin.stock.index')">Hapus filter</x-button>
                @endif
            </div>
        </form>

        @if ($filterInvalid)
            <x-flash type="warning" message="Sebagian filter tidak valid dan diabaikan. Periksa jenis dan rentang tanggal." class="mx-6 mb-4" />
        @endif

        @if ($movements->isEmpty())
            <x-empty-state icon="warehouse" title="Belum ada catatan stok">
                Catat stok masuk saat jagung dari petani tiba di gudang.
                <x-slot:action>@if (array_filter(array_intersect_key($filters, array_flip(['jenis', 'dari', 'sampai']))))<x-button variant="ghost" :href="route('admin.stock.index')">Hapus filter</x-button>@else<x-button type="button" icon="plus" x-data x-on:click="$dispatch('open-modal', 'stock-in')">Catat stok masuk</x-button>@endif</x-slot:action>
            </x-empty-state>
        @else
            <x-data-table :headers="['Tanggal', 'Jenis', 'Keterangan', ['label' => 'Jumlah', 'align' => 'right'], 'Dicatat oleh']">
                @foreach ($movements as $movement)
                    @php($signed = $movement->signedQty())
                    <tr>
                        <td>{{ tanggal($movement->moved_at) }}</td>
                        <td><x-chip :status="$movement->type" /></td>
                        <td class="max-w-md whitespace-normal! break-words">
                            {{ $movement->source_note ?? '—' }}
                        </td>
                        <td @class(['text-right font-bold', 'text-danger' => str_starts_with($signed, '-')])>
                            {{ str_starts_with($signed, '-') ? '−'.kg(ltrim($signed, '-')) : '+'.kg($signed) }}
                        </td>
                        <td>{{ $movement->recorder?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-data-table>

            @if ($movements->hasPages())
                <div class="border-t border-line px-6 py-4">{{ $movements->links() }}</div>
            @endif
        @endif
    </x-card>

    {{-- Stock in (BB-12) --}}
    <x-modal name="stock-in" title="Catat stok masuk" max-width="lg" :show="$errors->any() && old('_form') === 'in'" focusable>
        <form id="stock-in-form" method="POST" action="{{ route('admin.stock.in.store') }}" class="space-y-4 text-ink">
            @csrf
            <input type="hidden" name="_form" value="in">
            <x-input name="qty_kg" label="Jumlah" type="number" step="0.01" min="0.01" inputmode="decimal" suffix="kg" required />
            <x-input name="moved_at" label="Tanggal masuk" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
            <x-input name="source_note" label="Asal stok" placeholder="Beli dari petani, Desa …" help="Opsional, misalnya nama petani atau desa." />
        </form>
        <x-slot:footer>
            <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
            <x-button variant="primary" form="stock-in-form">Simpan stok masuk</x-button>
        </x-slot:footer>
    </x-modal>

    {{-- Adjustment: cannot push on hand below allocated --}}
    <x-modal name="stock-adjustment" title="Penyesuaian stok" max-width="lg" :show="$errors->any() && old('_form') === 'adjustment'" focusable>
        <p class="mb-4">Untuk koreksi hasil hitung ulang, susut, atau rusak. Stok di gudang tidak boleh lebih kecil dari stok yang sudah dialokasikan ({{ kg($summary['allocated']) }}).</p>
        <form id="stock-adjustment-form" method="POST" action="{{ route('admin.stock.adjustments.store') }}" class="space-y-4 text-ink">
            @csrf
            <input type="hidden" name="_form" value="adjustment">
            <x-select name="direction" label="Jenis penyesuaian" :options="['kurang' => 'Kurangi stok', 'tambah' => 'Tambah stok']" value="kurang" required />
            <x-input name="adjustment_kg" label="Jumlah" type="number" step="0.01" min="0.01" inputmode="decimal" suffix="kg" required />
            <x-input name="adjustment_date" label="Tanggal" type="date" :value="today()->toDateString()" :max="today()->toDateString()" required />
            <x-input name="adjustment_note" label="Alasan" placeholder="Susut setelah dijemur ulang" required />
        </form>
        <x-slot:footer>
            <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
            <x-button form="stock-adjustment-form">Simpan penyesuaian</x-button>
        </x-slot:footer>
    </x-modal>
</x-app-layout>
