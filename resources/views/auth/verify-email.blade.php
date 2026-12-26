<x-auth.card :titulo="__('Verificar E-mail')">
    <p class="mb-6 text-sm text-blue-100">
        {{ __('Obrigado por se inscrever! Antes de começar, você poderia verificar seu endereço de e-mail clicando no link que acabamos de enviar para você? Se você não recebeu o e-mail, teremos prazer em enviar outro.') }}
    </p>

    @if (session('status') == 'verification-link-sent')
        <x-ui.alert type="success" class="mb-4">
            {{ __('Um novo link de verificação foi enviado para o endereço de e-mail que você forneceu durante o registro.') }}
        </x-ui.alert>
    @endif

    <form method="POST" action="{{ route('verification.send') }}">
        @csrf
        <x-auth.button>{{ __('Reenviar E-mail de Verificação') }}</x-auth.button>
    </form>

    <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">
        @csrf
        <x-secondary-button type="submit">{{ __('Sair') }}</x-secondary-button>
    </form>
</x-auth.card>
