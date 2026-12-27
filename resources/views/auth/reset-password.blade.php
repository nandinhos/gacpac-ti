<x-auth.card :titulo="__('Redefinir Senha')">
    <form method="POST" action="{{ route('password.store') }}" class="space-y-6">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-auth.label for="email">{{ __('E-mail') }}</x-auth.label>
            <x-auth.input id="email" type="email" name="email" :value="old('email', is_string($request->email) ? $request->email : '')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2 !text-red-300" />
        </div>

        <div>
            <x-auth.label for="password">{{ __('Senha') }}</x-auth.label>
            <x-auth.input id="password" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2 !text-red-300" />
        </div>

        <div>
            <x-auth.label for="password_confirmation">{{ __('Confirmar Senha') }}</x-auth.label>
            <x-auth.input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2 !text-red-300" />
        </div>

        <x-auth.button>{{ __('Redefinir Senha') }}</x-auth.button>
    </form>
</x-auth.card>
