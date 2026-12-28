<div>
    <x-ui.page-header :title="__('Perfil do Usuário')" :subtitle="trim($user->rank.' '.$user->name).' · '.$user->email">
        <x-slot name="actions">
            <x-ui.badge :color="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Ativo' : 'Inativo' }}</x-ui.badge>
            <x-secondary-button :href="route('admin.users.index')" wire:navigate>{{ __('Voltar') }}</x-secondary-button>
        </x-slot>
    </x-ui.page-header>

    <div class="space-y-6">
    @if (session()->has('message'))
        <x-ui.alert type="success" dismissible :timeout="4000" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif
    @if (session()->has('error'))
        <x-ui.alert type="error" dismissible :timeout="4000" class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

            <!-- Cabeçalho do Perfil -->
            <x-ui.card>
                    <div class="flex flex-col md:flex-row items-start md:items-center gap-6">
                        <!-- Avatar -->
                        <div class="flex-shrink-0">
                            @if ($user->profile_photo_path)
                                <img class="h-24 w-24 rounded-full object-cover" src="{{ Storage::url($user->profile_photo_path) }}" alt="{{ $user->name }}">
                            @else
                                <div class="h-24 w-24 rounded-full bg-fab-blue/10 flex items-center justify-center text-fab-blue text-3xl font-bold">
                                    {{ substr($user->name, 0, 1) }}
                                </div>
                            @endif
                        </div>
                        
                        <!-- Info Principal -->
                        <div class="flex-1">
                            <div class="flex flex-col md:flex-row md:items-center gap-2 md:gap-4">
                                <h3 class="text-2xl font-bold text-gray-900">{{ $user->rank }} {{ $user->name }}</h3>
                                <div class="flex flex-wrap gap-2">
                                    @foreach($user->roles as $role)
                                        <x-ui.badge color="purple">{{ \App\Models\User::roleLabel($role->name) }}</x-ui.badge>
                                    @endforeach
                                </div>
                            </div>

                            <div class="mt-4 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4 text-sm">
                                <div>
                                    <span class="text-gray-500 font-medium">Email:</span>
                                    <span class="ml-1 text-gray-900">{{ $user->email }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 font-medium">ID Militar:</span>
                                    <span class="ml-1 text-gray-900 font-mono">{{ $user->military_id ?? 'N/A' }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 font-medium">Força:</span>
                                    <span class="ml-1 text-gray-900">{{ $user->force }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 font-medium">Organização:</span>
                                    <span class="ml-1 text-gray-900">{{ $user->organization }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 font-medium">Setor:</span>
                                    <span class="ml-1 text-gray-900">{{ $user->sector?->name ?? 'Não vinculado' }}</span>
                                </div>
                                <div>
                                    <span class="text-gray-500 font-medium">Criado em:</span>
                                    <span class="ml-1 text-gray-900">{{ $user->created_at?->format('d/m/Y') ?? 'N/A' }}</span>
                                </div>
                            </div>
                        </div>

                        <!-- Ações -->
                        <div class="flex gap-2">
                            @can('update', $user)
                            <x-primary-button :href="route('admin.users.edit', $user)" wire:navigate>
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                                Editar
                            </x-primary-button>
                            @endcan
                        </div>
                    </div>
            </x-ui.card>

            <!-- Tabs Navigation -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="border-b border-gray-200">
                    <nav aria-label="Seções do usuário" class="flex -mb-px">
                        <button type="button" wire:click="$set('tab', 'profile')"
                                @if($tab === 'profile') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $tab === 'profile' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <svg class="w-4 h-4 inline-block mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            {{ __('Perfil') }}
                        </button>

                        <button type="button" wire:click="$set('tab', 'assets')"
                                @if($tab === 'assets') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $tab === 'assets' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <svg class="w-4 h-4 inline-block mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                            </svg>
                            {{ __('Ativos') }}
                            <x-ui.badge :color="$assets->count() > 0 ? 'blue' : 'gray'" class="ml-1">{{ $assets->count() }}</x-ui.badge>
                        </button>

                        <button type="button" wire:click="$set('tab', 'custody')"
                                @if($tab === 'custody') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $tab === 'custody' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <svg class="w-4 h-4 inline-block mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            {{ __('Cautelas') }}
                            <x-ui.badge :color="$custodyAssetsCount > 0 ? 'blue' : 'gray'" class="ml-1">{{ $custodyAssetsCount }}</x-ui.badge>
                        </button>
                    </nav>
                </div>

                <div class="p-6 text-gray-900">
                    <!-- Tab: Perfil -->
                    @if($tab === 'profile')
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <h4 class="text-lg font-medium text-gray-900 mb-4">Informações Pessoais</h4>
                                <dl class="space-y-3">
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Nome Completo</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->name }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Email</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->email }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Tipo</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->is_military ? 'Militar' : 'Civil' }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Posto/Graduação</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->rank }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">ID Militar</dt>
                                        <dd class="text-sm text-gray-900 font-mono">{{ $user->military_id ?? 'N/A' }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <div>
                                <h4 class="text-lg font-medium text-gray-900 mb-4">Informações Organizacionais</h4>
                                <dl class="space-y-3">
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Força</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->force }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Organização</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->organization }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Setor</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->sector?->name ?? 'Não vinculado' }}</dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Status</dt>
                                        <dd class="text-sm text-gray-900">
                                            <x-ui.badge :color="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Ativo' : 'Inativo' }}</x-ui.badge>
                                        </dd>
                                    </div>
                                    <div class="flex justify-between border-b border-gray-100 pb-2">
                                        <dt class="text-sm font-medium text-gray-500">Criado em</dt>
                                        <dd class="text-sm text-gray-900">{{ $user->created_at?->format('d/m/Y H:i') ?? 'N/A' }}</dd>
                                    </div>
                                </dl>
                            </div>

                            <div class="md:col-span-2">
                                <h4 class="text-lg font-medium text-gray-900 mb-4">Funções e Permissões</h4>
                                <div class="flex flex-wrap gap-2">
                                    @forelse($user->roles as $role)
                                        <x-ui.badge color="purple">{{ \App\Models\User::roleLabel($role->name) }}</x-ui.badge>
                                    @empty
                                        <span class="text-gray-500 text-sm">Nenhuma função atribuída</span>
                                    @endforelse
                                </div>
                            </div>
                        </div>
                    @endif

                    <!-- Tab: Ativos -->
                    @if($tab === 'assets')
                        <x-ui.table>
                            <x-slot name="head"><x-ui.th>BMP (patrimônio)</x-ui.th><x-ui.th>Descrição</x-ui.th><x-ui.th>Categoria</x-ui.th><x-ui.th>Status</x-ui.th></x-slot>

                            @forelse($assets as $asset)
                            <tr wire:key="asset-{{ $asset->id }}" class="cursor-pointer" onclick="window.location='{{ route('assets.edit', $asset) }}'">
                                <x-ui.td label="BMP (patrimônio)"><span class="font-mono text-fab-blue hover:underline">{{ $asset->patrimony_number ?? $asset->patrimony_id ?? 'N/A' }}</span></x-ui.td>
                                <x-ui.td label="Descrição"><span class="text-gray-900">{{ $asset->description ?? $asset->name ?? 'Sem descrição' }}</span> <x-ui.demo-badge :record="$asset" /></x-ui.td>
                                <x-ui.td label="Categoria">{{ $asset->category_name ?? 'N/A' }}</x-ui.td>
                                <x-ui.td label="Status"><x-ui.badge :status="$asset->status" /></x-ui.td>
                            </tr>
                            @empty
                            <x-ui.empty-row :colspan="4" message="Nenhum ativo. Este usuário não possui ativos vinculados." />
                            @endforelse
                        </x-ui.table>
                    @endif

                    <!-- Tab: Cautelas -->
                    @if($tab === 'custody')
                        @if($custodyLogs->count() > 0)
                            <div class="space-y-6">
                                @foreach($custodyLogs as $log)
                                    <div class="border border-gray-200 rounded-lg overflow-hidden">
                                        <div class="bg-gray-50 px-6 py-3 border-b border-gray-200">
                                            <div class="flex items-center justify-between">
                                                <div class="flex items-center gap-4">
                                                    <span class="text-sm font-medium text-gray-700">Cautela #{{ $log->cautela_number }}</span> <x-ui.demo-badge :record="$log" />
                                                    <span class="text-xs text-gray-500">{{ $log->checkout_date?->format('d/m/Y') ?? 'N/A' }}</span>
                                                </div>
                                                <x-ui.badge color="yellow">Em Cautela</x-ui.badge>
                                            </div>
                                        </div>
                                        <x-ui.table>
                                            <x-slot name="head"><x-ui.th>BMP (patrimônio)</x-ui.th><x-ui.th>Descrição</x-ui.th><x-ui.th>Categoria</x-ui.th></x-slot>

                                            @forelse($log->assets as $asset)
                                            <tr wire:key="custody-asset-{{ $asset->id }}" class="cursor-pointer" onclick="window.location='{{ route('assets.edit', $asset) }}'">
                                                <x-ui.td label="BMP (patrimônio)"><span class="font-mono text-fab-blue hover:underline">{{ $asset->patrimony_number ?? $asset->patrimony_id ?? 'N/A' }}</span></x-ui.td>
                                                <x-ui.td label="Descrição"><span class="text-gray-900">{{ $asset->description ?? $asset->name ?? 'Sem descrição' }}</span> <x-ui.demo-badge :record="$asset" /></x-ui.td>
                                                <x-ui.td label="Categoria">{{ $asset->category_name ?? 'N/A' }}</x-ui.td>
                                            </tr>
                                            @empty
                                            <x-ui.empty-row :colspan="3" message="Nenhum item nesta cautela." />
                                            @endforelse
                                        </x-ui.table>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <x-ui.table>
                                <x-ui.empty-row :colspan="1" message="Nenhuma cautela ativa. Este usuário não possui itens sob cautela no momento." />
                            </x-ui.table>
                        @endif
                    @endif
                </div>
            </div>
    </div>
</div>
