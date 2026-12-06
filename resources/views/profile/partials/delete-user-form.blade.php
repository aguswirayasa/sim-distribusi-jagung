{{--
    Buyers only (admins cannot delete their account). A buyer with orders cannot
    delete it: order history must stay (CustomerService::deleteBuyerAccount).
--}}
<section class="space-y-5">
    <header>
        <h2 class="text-lg font-bold text-ink">{{ __('Delete Account') }}</h2>
        <p class="mt-1 text-ink-muted">
            @if ($canDeleteAccount)
                Akun dan data profil usaha Anda akan dihapus permanen.
            @else
                Akun tidak dapat dihapus karena Anda sudah memiliki pesanan. Riwayat pesanan harus tetap tersimpan; hubungi admin bila perlu menutup akun.
            @endif
        </p>
    </header>

    @if ($canDeleteAccount)
        <x-button
            type="button"
            variant="danger"
            icon="trash-2"
            x-data=""
            x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')"
        >{{ __('Delete Account') }}</x-button>

        <x-modal name="confirm-user-deletion" title="Hapus akun Anda?" max-width="md" :show="$errors->userDeletion->isNotEmpty()" focusable>
            <form id="delete-user-form" method="post" action="{{ route('profile.destroy') }}">
                @csrf
                @method('delete')

                <p>Masukkan kata sandi untuk mengonfirmasi. Tindakan ini tidak dapat dibatalkan.</p>

                <div class="mt-4">
                    <label for="delete_password" class="label">Kata sandi</label>
                    <input id="delete_password" name="password" type="password" class="input" autocomplete="current-password"
                        @if ($errors->userDeletion->has('password')) aria-invalid="true" aria-describedby="delete_password-error" @endif>
                    @foreach ($errors->userDeletion->get('password') as $message)
                        <p id="delete_password-error" class="mt-1.5 text-[13px] text-danger">{{ $message }}</p>
                    @endforeach
                </div>
            </form>

            <x-slot:footer>
                <x-button type="button" x-on:click="$dispatch('close')">Batal</x-button>
                <x-button variant="danger" form="delete-user-form">Ya, hapus akun</x-button>
            </x-slot:footer>
        </x-modal>
    @endif
</section>
