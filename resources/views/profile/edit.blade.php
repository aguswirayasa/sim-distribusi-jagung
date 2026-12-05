<x-app-layout title="Profil">
    <x-page-head title="Profil" help="Data akun dan kata sandi Anda." />

    <div class="grid max-w-2xl gap-6">
        <x-card>
            @include('profile.partials.update-profile-information-form')
        </x-card>

        <x-card>
            @include('profile.partials.update-password-form')
        </x-card>

        @unless (auth()->user()->isAdmin())
            <x-card>
                @include('profile.partials.delete-user-form')
            </x-card>
        @endunless
    </div>
</x-app-layout>
