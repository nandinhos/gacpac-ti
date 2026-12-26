<x-auth.card :titulo="__('Confirmar Senha')">
    <p class="mb-6 text-sm text-blue-100">
        {{ __('Esta é uma área segura do aplicativo. Por favor, confirme sua senha antes de continuar.') }}
    </p>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-6">
        @csrf

        <div>
            <x-auth.label for="password">{{ __('Senha') }}</x-auth.label>
            <x-auth.input id="password" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2 !text-red-300" />
        </div>

        <x-auth.button>{{ __('Confirmar') }}</x-auth.button>
    </form>
</x-auth.card>
