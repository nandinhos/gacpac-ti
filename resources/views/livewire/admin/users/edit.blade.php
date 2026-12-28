<div>
    <x-ui.page-header :title="__('Editar Usuário')" :subtitle="$user->rank.' '.$user->name">
        <x-slot name="actions">
            <x-ui.icon-button label="Voltar" :href="route('admin.users.index')" wire:navigate>
                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
            </x-ui.icon-button>
        </x-slot>
    </x-ui.page-header>

    @if (session()->has('message'))
        <x-ui.alert type="success" :timeout="4000" class="mb-4">{{ session('message') }}</x-ui.alert>
    @endif
    @if (session()->has('error'))
        <x-ui.alert type="error" :timeout="4000" class="mb-4">{{ session('error') }}</x-ui.alert>
    @endif

    <x-ui.card>
                    <form wire:submit="update" class="space-y-8">
                        <!-- Seção: Tipo de Usuário -->
                        <div>
                            <h2 class="text-lg font-medium text-gray-900 mb-4">Tipo de Usuário</h2>
                            <div class="bg-gray-50 p-4 rounded-lg">
                                <div class="flex items-center">
                                    <input wire:model.live="is_military" id="is_military" type="checkbox" class="h-4 w-4 text-fab-blue focus:ring-fab-blue border-gray-300 rounded">
                                    <label for="is_military" class="ml-2 block text-sm font-medium text-gray-700">
                                        Usuário Militar
                                    </label>
                                </div>
                                <p class="mt-1 text-xs text-gray-500">Desmarque para usuários civis</p>
                            </div>
                        </div>

                        <!-- Seção: Dados Pessoais -->
                        <div class="border-t pt-6">
                            <h2 class="text-lg font-medium text-gray-900 mb-4">Dados Pessoais</h2>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <!-- Nome -->
                                <div>
                                    <x-input-label for="name">Nome Completo <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input wire:model="name" type="text" id="name" class="mt-1 block w-full" />
                                    <x-input-error :messages="$errors->get('name')" class="mt-1" />
                                </div>

                                <!-- Email -->
                                <div>
                                    <x-input-label for="email">Email <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input wire:model="email" type="email" id="email" class="mt-1 block w-full" />
                                    <x-input-error :messages="$errors->get('email')" class="mt-1" />
                                </div>

                                <!-- Força -->
                                <div>
                                    <x-input-label for="force">Força <span class="text-red-500">*</span></x-input-label>
                                    <x-select wire:model="force" id="force" class="mt-1 block w-full">
                                        @foreach($forces as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-input-error :messages="$errors->get('force')" class="mt-1" />
                                </div>

                                <!-- Posto/Graduação -->
                                <div>
                                    <x-input-label for="rank">Posto/Graduação <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input wire:model="rank" type="text" id="rank" class="mt-1 block w-full" />
                                    <x-input-error :messages="$errors->get('rank')" class="mt-1" />
                                </div>

                                <!-- ID Militar -->
                                <div>
                                    <x-input-label for="military_id">ID Militar (SARAM) <span class="text-red-500">*</span></x-input-label>
                                    <x-text-input wire:model="military_id" type="text" id="military_id" class="mt-1 block w-full" />
                                    <x-input-error :messages="$errors->get('military_id')" class="mt-1" />
                                </div>

                                <!-- Organização -->
                                <div>
                                    <x-input-label for="organization">Organização <span class="text-red-500">*</span></x-input-label>
                                    <x-select wire:model="organization" id="organization" class="mt-1 block w-full">
                                        @foreach($organizations as $key => $label)
                                            <option value="{{ $key }}">{{ $label }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-input-error :messages="$errors->get('organization')" class="mt-1" />
                                </div>

                                <!-- Setor -->
                                <div>
                                    <x-input-label for="sector_id">Setor</x-input-label>
                                    <x-select wire:model="sector_id" id="sector_id" class="mt-1 block w-full">
                                        <option value="">Selecione um setor...</option>
                                        @foreach($sectors as $sector)
                                            <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                                        @endforeach
                                    </x-select>
                                    <x-input-error :messages="$errors->get('sector_id')" class="mt-1" />
                                </div>

                                <!-- Status -->
                                <div>
                                    <x-input-label for="is_active">Status</x-input-label>
                                    <x-select wire:model="is_active" id="is_active" class="mt-1 block w-full">
                                        <option value="1">Ativo</option>
                                        <option value="0">Inativo</option>
                                    </x-select>
                                    <x-input-error :messages="$errors->get('is_active')" class="mt-1" />
                                </div>
                            </div>
                        </div>

                        <!-- Seção: Funções (Roles) -->
                        <div class="border-t pt-6">
                            <h2 class="text-lg font-medium text-gray-900 mb-4">Funções (Roles) <span class="text-red-500">*</span></h2>
                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                                @foreach($roles as $role)
                                    <div class="flex items-center">
                                        <input wire:model="selectedRoles" id="role_{{ $role->id }}" type="checkbox" value="{{ $role->name }}" class="h-4 w-4 text-fab-blue focus:ring-fab-blue border-gray-300 rounded">
                                        <label for="role_{{ $role->id }}" class="ml-2 block text-sm text-gray-700">
                                            {{ \App\Models\User::roleLabel($role->name) }}
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('selectedRoles')" class="mt-1" />
                        </div>

                        <!-- Seção: Reset de Senha -->
                        <div class="border-t pt-6">
                            <h2 class="text-lg font-medium text-gray-900 mb-4">Redefinir Senha</h2>
                            
                            <div class="bg-gray-50 p-4 rounded-lg mb-4">
                                <div class="flex items-center">
                                    <input wire:model.live="resetPassword" id="resetPassword" type="checkbox" class="h-4 w-4 text-fab-blue focus:ring-fab-blue border-gray-300 rounded">
                                    <label for="resetPassword" class="ml-2 block text-sm font-medium text-gray-700">
                                        Redefinir senha do usuário
                                    </label>
                                </div>
                            </div>

                            @if($resetPassword)
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                    <div>
                                        <x-input-label for="newPassword">Nova Senha <span class="text-red-500">*</span></x-input-label>
                                        <x-text-input wire:model="newPassword" type="password" id="newPassword" class="mt-1 block w-full" />
                                        <x-input-error :messages="$errors->get('newPassword')" class="mt-1" />
                                    </div>
                                    <div>
                                        <x-input-label for="newPasswordConfirmation">Confirmar Nova Senha <span class="text-red-500">*</span></x-input-label>
                                        <x-text-input wire:model="newPasswordConfirmation" type="password" id="newPasswordConfirmation" class="mt-1 block w-full" />
                                        <x-input-error :messages="$errors->get('newPasswordConfirmation')" class="mt-1" />
                                    </div>
                                </div>
                            @endif
                        </div>

                        <!-- Botões -->
                        <div class="flex items-center justify-end gap-4 pt-6 border-t">
                            <x-secondary-button href="{{ route('admin.users.show', $user) }}" wire:navigate>
                                Cancelar
                            </x-secondary-button>
                            <x-primary-button>
                                <span wire:loading.remove wire:target="update">Salvar Alterações</span>
                                <span wire:loading wire:target="update">Salvando...</span>
                            </x-primary-button>
                        </div>
                    </form>
    </x-ui.card>
</div>
