<x-guest-layout>
    <div class="min-h-screen flex flex-col items-center justify-center gap-4 p-6 text-center bg-gray-100">
        <h1 class="text-xl font-semibold text-gray-800">Você não tem acesso</h1>
        <p class="text-sm text-gray-600">
            Seu usuário não tem permissão para esta página ou ação.
            Peça ao administrador do sistema para liberar o seu acesso.
        </p>

        @auth
            @can('system.access')
                <a href="{{ route('dashboard') }}" class="block text-sm font-medium text-fab-blue hover:text-fab-blue-hover">
                    Voltar ao painel
                </a>
            @endcan

            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <x-primary-button>Sair</x-primary-button>
            </form>
        @endauth
    </div>
</x-guest-layout>
