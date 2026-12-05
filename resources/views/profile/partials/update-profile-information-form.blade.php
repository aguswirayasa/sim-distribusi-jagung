{{-- Account fields for everyone; buyers also edit their customer profile (B-01). --}}
<section>
    <header>
        <h2 class="text-lg font-bold text-ink">{{ $user->isBuyer() ? 'Data akun dan usaha' : 'Data akun' }}</h2>
        <p class="mt-1 text-ink-muted">
            {{ $user->isBuyer() ? 'Nama, email, kontak, dan alamat pengiriman bawaan Anda.' : 'Nama dan email untuk masuk.' }}
        </p>
    </header>

    <form id="send-verification" method="post" action="{{ route('verification.send') }}">
        @csrf
    </form>

    <form method="post" action="{{ route('profile.update') }}" class="mt-6 space-y-5">
        @csrf
        @method('patch')

        @if ($user->isBuyer() && ! $customer)
            <x-flash type="warning" message="Lengkapi data usaha dan alamat Anda agar bisa membuat pesanan." />
        @endif

        <x-input name="name" label="Nama lengkap" :value="$user->name" required autofocus autocomplete="name" />

        <div>
            <x-input name="email" label="Email" type="email" :value="$user->email" required autocomplete="username" />

            @if ($user instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && ! $user->hasVerifiedEmail())
                <p class="mt-2 text-ink">
                    {{ __('Your email address is unverified.') }}
                    <button form="send-verification" class="text-primary underline">{{ __('Click here to re-send the verification email.') }}</button>
                </p>

                @if (session('status') === 'verification-link-sent')
                    <p class="mt-2 font-bold text-primary">{{ __('A new verification link has been sent to your email address.') }}</p>
                @endif
            @endif
        </div>

        @if ($user->isBuyer())
            <x-input name="phone" label="Nomor telepon / WhatsApp" type="tel" inputmode="tel" :value="$customer?->phone" required autocomplete="tel" />
            <x-input name="business_name" label="Nama usaha" :value="$customer?->business_name" autocomplete="organization" help="Opsional." />
            <x-select
                name="regency"
                label="Kabupaten"
                :options="array_combine($regencyOptions = array_values(array_unique(array_filter([...$regencies, $customer?->regency]))), $regencyOptions)"
                :value="$customer?->regency"
                placeholder="Pilih kabupaten"
                required
            />
            <x-textarea name="address" label="Alamat lengkap" :value="$customer?->address" rows="3" required autocomplete="street-address" />
        @endif

        <div class="flex items-center gap-4">
            <x-button variant="primary">Simpan</x-button>

            @if (session('status') === 'profile-updated')
                <p
                    x-data="{ show: true }"
                    x-show="show"
                    x-transition
                    x-init="setTimeout(() => show = false, 2000)"
                    class="text-ink-muted"
                >Tersimpan.</p>
            @endif
        </div>
    </form>
</section>
