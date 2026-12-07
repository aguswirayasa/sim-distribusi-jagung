@php
    $profile = $settings['business_profile'];
    $bankRows = old('bank_accounts', $settings['bank_accounts']);
    $regencyRows = old('regencies', $settings['regencies']);
    $rowErrors = collect($errors->getMessages())
        ->filter(fn ($m, $key) => str_starts_with($key, 'bank_accounts.') || str_starts_with($key, 'regencies.'))
        ->map(fn ($m) => $m[0]);
@endphp

<x-app-layout title="Pengaturan">
    <x-page-head title="Pengaturan" help="Profil usaha, rekening untuk pembayaran, kabupaten tujuan, dan aturan stok serta penawaran." />

    <form method="POST" action="{{ route('admin.settings.update') }}" class="max-w-4xl space-y-6" novalidate>
        @csrf
        @method('PUT')

        @if ($errors->any())
            <x-flash type="error" message="Pengaturan belum disimpan. Periksa kolom yang ditandai." />
        @endif

        <x-card title="Profil usaha">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-input name="business_profile[name]" label="Nama usaha" :value="$profile['name']" required />
                <x-input name="business_profile[owner]" label="Nama pemilik" :value="$profile['owner']" />
                <x-input name="business_profile[phone]" label="Telepon / WhatsApp" type="tel" inputmode="tel" :value="$profile['phone']" />
                <x-input name="business_profile[email]" label="Email" type="email" :value="$profile['email']" />
                <x-textarea name="business_profile[address]" label="Alamat" :value="$profile['address']" rows="2" class="sm:col-span-2" help="Tampil di surat jalan dan laporan." />
            </div>
        </x-card>

        {{-- Repeatable rows (Alpine). Server errors are keyed by row index. --}}
        <x-card title="Rekening bank">
            <div
                x-data="{
                    next: {{ count($bankRows) }},
                    rows: @js(collect($bankRows)->values()->map(fn ($row, $i) => ['key' => $i, 'bank' => $row['bank'] ?? '', 'account_number' => $row['account_number'] ?? '', 'account_name' => $row['account_name'] ?? ''])),
                    errors: @js($rowErrors),
                    add() { this.rows.push({ key: this.next++, bank: '', account_number: '', account_name: '' }); this.$nextTick(() => this.$refs.bankList.querySelector('div[data-row]:last-child input')?.focus()); },
                    remove(i) { this.rows.splice(i, 1); this.errors = {}; },
                    err(i, field) { return this.errors[`bank_accounts.${i}.${field}`] ?? null; },
                }"
                class="space-y-4"
            >
                <p class="text-ink-muted">Ditampilkan kepada pembeli sebagai tujuan transfer pembayaran.</p>
                @error('bank_accounts')<p class="text-[13px] text-danger">{{ $message }}</p>@enderror

                <div x-ref="bankList" class="space-y-3">
                    <template x-for="(row, i) in rows" :key="row.key">
                        <div data-row class="grid gap-3 rounded-md border border-line p-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-start">
                            <div>
                                <label class="label" :for="`bank_${row.key}`">Nama bank</label>
                                <input class="input" :id="`bank_${row.key}`" :name="`bank_accounts[${i}][bank]`" x-model="row.bank" placeholder="BRI" :class="err(i, 'bank') && 'border-danger!'" :aria-invalid="err(i, 'bank') ? 'true' : null">
                                <p class="mt-1.5 text-[13px] text-danger" x-show="err(i, 'bank')" x-text="err(i, 'bank')"></p>
                            </div>
                            <div>
                                <label class="label" :for="`account_number_${row.key}`">Nomor rekening</label>
                                <input class="input tabular" inputmode="numeric" :id="`account_number_${row.key}`" :name="`bank_accounts[${i}][account_number]`" x-model="row.account_number" :class="err(i, 'account_number') && 'border-danger!'" :aria-invalid="err(i, 'account_number') ? 'true' : null">
                                <p class="mt-1.5 text-[13px] text-danger" x-show="err(i, 'account_number')" x-text="err(i, 'account_number')"></p>
                            </div>
                            <div>
                                <label class="label" :for="`account_name_${row.key}`">Atas nama</label>
                                <input class="input" :id="`account_name_${row.key}`" :name="`bank_accounts[${i}][account_name]`" x-model="row.account_name" :class="err(i, 'account_name') && 'border-danger!'" :aria-invalid="err(i, 'account_name') ? 'true' : null">
                                <p class="mt-1.5 text-[13px] text-danger" x-show="err(i, 'account_name')" x-text="err(i, 'account_name')"></p>
                            </div>
                            <div class="sm:pt-[26px]">
                                <x-button type="button" variant="ghost" icon="trash-2" class="text-danger! max-sm:-ml-2.5" x-on:click="remove(i)" x-bind:aria-label="`Hapus rekening ${i + 1}`">
                                    <span class="sm:sr-only">Hapus rekening</span>
                                </x-button>
                            </div>
                        </div>
                    </template>
                </div>

                <p x-show="rows.length === 0" class="rounded-md border border-dashed border-line px-4 py-6 text-center text-ink-muted">Belum ada rekening. Pembeli tidak akan melihat tujuan transfer.</p>

                <x-button type="button" icon="plus" x-on:click="add()">Tambah rekening</x-button>
            </div>
        </x-card>

        <x-card title="Kabupaten tujuan">
            <div
                x-data="{
                    next: {{ count($regencyRows) }},
                    rows: @js(collect($regencyRows)->values()->map(fn ($name, $i) => ['key' => $i, 'name' => (string) $name])),
                    errors: @js($rowErrors),
                    add() { this.rows.push({ key: this.next++, name: '' }); this.$nextTick(() => this.$refs.regencyList.querySelector('div[data-row]:last-child input')?.focus()); },
                    remove(i) { this.rows.splice(i, 1); this.errors = {}; },
                    err(i) { return this.errors[`regencies.${i}`] ?? null; },
                }"
                class="space-y-4"
            >
                <p class="text-ink-muted">Pilihan kabupaten saat pembeli mendaftar, mengubah profil, dan membuat pesanan.</p>
                @error('regencies')<p class="text-[13px] text-danger">{{ $message }}</p>@enderror

                <div x-ref="regencyList" class="grid gap-3 sm:grid-cols-2">
                    <template x-for="(row, i) in rows" :key="row.key">
                        <div data-row>
                            <div class="flex items-center gap-2">
                                <label class="sr-only" :for="`regency_${row.key}`" x-text="`Kabupaten ${i + 1}`"></label>
                                <input class="input" :id="`regency_${row.key}`" :name="`regencies[${i}]`" x-model="row.name" placeholder="Nama kabupaten" :class="err(i) && 'border-danger!'" :aria-invalid="err(i) ? 'true' : null">
                                <x-button type="button" variant="ghost" icon="trash-2" class="shrink-0 text-danger!" x-on:click="remove(i)" x-bind:aria-label="`Hapus ${row.name || 'kabupaten'}`" />
                            </div>
                            <p class="mt-1.5 text-[13px] text-danger" x-show="err(i)" x-text="err(i)"></p>
                        </div>
                    </template>
                </div>

                <x-button type="button" icon="plus" x-on:click="add()">Tambah kabupaten</x-button>
            </div>
        </x-card>

        <x-card title="Stok dan penawaran">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-input name="low_stock_kg" label="Batas stok menipis" type="number" step="0.01" min="0" inputmode="decimal" suffix="kg" :value="(string) (float) $settings['low_stock_kg']" required help="Di bawah angka ini, halaman persediaan menandai stok menipis." />
                <x-input name="offer_valid_days" label="Masa berlaku penawaran" type="number" step="1" min="1" max="30" inputmode="numeric" suffix="hari" :value="$settings['offer_valid_days']" required help="Tanggal berlaku penawaran baru diisi otomatis dari angka ini." />
            </div>
        </x-card>

        <div class="flex justify-end">
            <x-button variant="primary" icon="check">Simpan pengaturan</x-button>
        </div>
    </form>
</x-app-layout>
