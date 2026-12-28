<div>
    <x-ui.page-header :title="__('Gestão de Usuários')" subtitle="Gerenciamento completo de usuários, funções e permissões">
        @can('create', \App\Models\User::class)
            <x-slot name="actions">
                <x-primary-button :href="route('admin.users.create')" wire:navigate>
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                    {{ __('Novo Usuário') }}
                </x-primary-button>
            </x-slot>
        @endcan
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert type="success" dismissible :timeout="4000" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif
    @if (session()->has('error'))
        <x-ui.alert type="error" dismissible :timeout="4000" class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

    <x-ui.card>
        <div class="mb-4">
            <x-text-input wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar por nome, email, ID militar ou posto..." class="block w-full" />
        </div>

        <div class="mb-6 grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
            <div>
                <x-input-label for="filterForce">Força</x-input-label>
                <x-select id="filterForce" wire:model.live="filterForce" class="mt-1 block w-full">
                    <option value="">Todas</option>
                    @foreach($forces as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <x-input-label for="filterOrganization">Organização</x-input-label>
                <x-select id="filterOrganization" wire:model.live="filterOrganization" class="mt-1 block w-full">
                    <option value="">Todas</option>
                    @foreach($organizations as $key => $label)
                        <option value="{{ $key }}">{{ $label }}</option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <x-input-label for="filterRole">Função</x-input-label>
                <x-select id="filterRole" wire:model.live="filterRole" class="mt-1 block w-full">
                    <option value="">Todas</option>
                    @foreach($roles as $role)
                        <option value="{{ $role->name }}">{{ \App\Models\User::roleLabel($role->name) }}</option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <x-input-label for="filterSector">Setor</x-input-label>
                <x-select id="filterSector" wire:model.live="filterSector" class="mt-1 block w-full">
                    <option value="">Todos</option>
                    @foreach($sectors as $sector)
                        <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                    @endforeach
                </x-select>
            </div>
            <div>
                <x-input-label for="filterStatus">Status</x-input-label>
                <x-select id="filterStatus" wire:model.live="filterStatus" class="mt-1 block w-full">
                    <option value="">Todos</option>
                    <option value="active">Ativo</option>
                    <option value="inactive">Inativo</option>
                </x-select>
            </div>
        </div>

        @if($search || $filterForce || $filterOrganization || $filterRole || $filterStatus !== '' || $filterSector)
            <div class="mb-4 flex justify-end">
                <x-secondary-button wire:click="clearFilters">Limpar filtros</x-secondary-button>
            </div>
        @endif

        <x-ui.table>
            <x-slot name="head">
                <x-ui.th sort="name">Usuário</x-ui.th>
                <x-ui.th sort="military_id">ID Militar</x-ui.th>
                <x-ui.th sort="organization">Organização</x-ui.th>
                <x-ui.th sort="sector_id">Setor</x-ui.th>
                <x-ui.th>Funções</x-ui.th>
                <x-ui.th sort="is_active" align="center">Status</x-ui.th>
                <x-ui.th align="right">Ações</x-ui.th>
            </x-slot>

            @forelse ($users as $user)
                <tr wire:key="user-{{ $user->id }}">
                    <x-ui.td label="Usuário">
                        <div class="flex items-center gap-4">
                            <div class="flex-shrink-0 h-10 w-10">
                                @if ($user->profile_photo_path)
                                    <img class="h-10 w-10 rounded-full object-cover" src="{{ Storage::url($user->profile_photo_path) }}" alt="{{ $user->name }}">
                                @else
                                    <div class="h-10 w-10 rounded-full bg-fab-blue/10 flex items-center justify-center text-fab-blue font-bold">
                                        {{ mb_substr($user->name, 0, 1) }}
                                    </div>
                                @endif
                            </div>
                            <div class="min-w-0">
                                <div class="text-sm font-medium text-gray-900">{{ $user->name }}</div> <x-ui.demo-badge :record="$user" />
                                <div class="break-all">{{ $user->email }}</div>
                                <div class="text-xs text-gray-400">{{ $user->rank }}</div>
                            </div>
                        </div>
                    </x-ui.td>
                    <x-ui.td label="ID Militar">
                        <div class="text-gray-900 font-mono">{{ $user->military_id ?? 'N/A' }}</div>
                        <div class="text-xs">{{ $user->force }}</div>
                    </x-ui.td>
                    <x-ui.td label="Organização">{{ $user->organization }}</x-ui.td>
                    <x-ui.td label="Setor">
                        @if($user->sector)
                            <x-ui.badge color="blue">{{ $user->sector->name }}</x-ui.badge>
                        @else
                            <span class="text-gray-400">-</span>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Funções">
                        @foreach($user->roles as $role)
                            <x-ui.badge color="purple">{{ \App\Models\User::roleLabel($role->name) }}</x-ui.badge>
                        @endforeach
                    </x-ui.td>
                    <x-ui.td label="Status" align="center">
                        <x-ui.badge :color="$user->is_active ? 'green' : 'red'">{{ $user->is_active ? 'Ativo' : 'Inativo' }}</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td actions>
                        <x-ui.icon-button label="Visualizar" :href="route('admin.users.show', $user)" wire:navigate>
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" /></svg>
                        </x-ui.icon-button>
                        @can('update', $user)
                            <x-ui.icon-button label="Editar" :href="route('admin.users.edit', $user)" wire:navigate>
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                            </x-ui.icon-button>
                            @if ($user->is_active)
                                <x-ui.icon-button label="Desativar" danger x-data x-on:click="$dispatch('open-confirm-deactivate-user', { id: {{ $user->id }} })">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" /></svg>
                                </x-ui.icon-button>
                            @else
                                <x-ui.icon-button label="Ativar" x-data x-on:click="$dispatch('open-confirm-activate-user', { id: {{ $user->id }} })">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                                </x-ui.icon-button>
                            @endif
                        @endcan
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="7" message="Nenhum usuário encontrado. Tente ajustar os filtros de busca." />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $users->links() }}
        </div>
    </x-ui.card>

    <div x-data="{ userId: null }" x-on:open-confirm-deactivate-user.window="userId = $event.detail.id">
        <x-confirm-modal
            id="deactivate-user"
            title="Desativar Usuário"
            message="O usuário perde o acesso ao sistema. O histórico é mantido e ele pode ser reativado."
            confirmText="Desativar"
        >
            <x-danger-button type="button" class="justify-center" x-bind:data-id="userId" wire:click="toggleStatus($event.currentTarget.dataset.id)">
                Desativar
            </x-danger-button>
        </x-confirm-modal>
    </div>

    <div x-data="{ userId: null }" x-on:open-confirm-activate-user.window="userId = $event.detail.id">
        <x-confirm-modal
            id="activate-user"
            title="Ativar Usuário"
            message="O usuário volta a ter acesso ao sistema."
            confirmText="Ativar"
            confirmColor="green"
        >
            <x-primary-button type="button" class="justify-center" x-bind:data-id="userId" wire:click="toggleStatus($event.currentTarget.dataset.id)">
                Ativar
            </x-primary-button>
        </x-confirm-modal>
    </div>
</div>
