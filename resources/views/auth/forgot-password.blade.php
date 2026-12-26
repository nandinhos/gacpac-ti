<x-auth.card :titulo="__('Recuperar Acesso')">
    <p class="mb-6 text-sm text-blue-100">
        {{ __('Esqueceu sua senha? Sem problemas. Basta nos informar seu endereço de e-mail e enviaremos um link de redefinição de senha que permitirá que você escolha uma nova.') }}
    </p>

    <x-auth-session-status class="mb-6 !text-green-300" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" class="space-y-6">
        @csrf

        <div>
            <x-auth.label for="email">{{ __('E-mail') }}</x-auth.label>
            <x-auth.input id="email" type="email" name="email" :value="old('email')" required autofocus />
            <x-input-error :messages="$errors->get('email')" class="mt-2 !text-red-300" />
        </div>

        <x-auth.button>{{ __('Enviar Link de Redefinição de Senha') }}</x-auth.button>
    </form>
</x-auth.card>
