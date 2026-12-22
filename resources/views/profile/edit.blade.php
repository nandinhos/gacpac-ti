<x-sgaiti-layout>
    <x-ui.page-header :title="__('Perfil')" />

    <div class="space-y-6">
        <x-ui.card>
            <div class="max-w-xl">
                @include('profile.partials.update-profile-information-form')
            </div>
        </x-ui.card>

        <x-ui.card>
            <div class="max-w-xl">
                @include('profile.partials.update-password-form')
            </div>
        </x-ui.card>
    </div>
</x-sgaiti-layout>
