<div>
    <x-ui.page-header :title="__('Inventário: ').' '.$inventory->commission_number">
        <x-slot name="actions">
            <x-ui.badge :color="['Concluído' => 'green', 'Reaberto' => 'yellow'][$inventory->status] ?? 'blue'">{{ $inventory->status }}</x-ui.badge>
            @if($inventory->is_commission)
                <x-ui.badge color="purple">{{ __('Comissão') }}</x-ui.badge>
            @endif
            <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
            @if($inventory->status === 'Concluído')
            @can('inventory.approve')
                <x-secondary-button wire:click="openReopenModal">{{ __('Reabrir Inventário') }}</x-secondary-button>
            @endcan
            @endif
            <x-primary-button :href="route('inventory.pdf', $inventory)" target="_blank">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                {{ __('Relatório PDF') }}
            </x-primary-button>
        </x-slot>
    </x-ui.page-header>

    <div x-data="inventoryScanner()" x-on:modal-closed.window="$event.detail === 'qr-scanner' && stopScan()" x-on:pagehide.window="stopScan()">
        <!-- Scanner Area -->
        @if($inventory->status !== 'Concluído')
        <div class="mb-6 bg-white shadow sm:rounded-lg">
            <div class="p-6">
                @can('update', $inventory)
                <div x-show="! scanning" class="mb-4 empty:hidden">
                    @include('livewire.inventory.partials.scan-notice', ['place' => 'tela'])
                </div>
                <form wire:submit.prevent="findAsset" class="flex flex-col md:flex-row items-center gap-4">
                    <div class="flex-1 w-full relative">
                        <x-text-input 
                            wire:model="qrCodeInput" 
                            type="text" 
                            class="w-full pl-12" 
                            placeholder="BMP, código ou nº de série" 
                            id="codigo-inventario"
                            aria-label="Código do ativo"
                            x-on:asset-found.window="scanning || $el.focus()"
                        />
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <svg class="h-5 w-5 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v1m6 11h2m-6 0h-2v4m0-11v3m0 0h.01M12 12h4.01M16 20h4M4 12h4m12 0h.01M5 8h2a1 1 0 001-1V5a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1zm12 0h2a1 1 0 001-1V5a1 1 0 00-1-1h-2a1 1 0 00-1 1v2a1 1 0 001 1zM5 16h2a1 1 0 001-1v-2a1 1 0 00-1-1H5a1 1 0 00-1 1v2a1 1 0 001 1z" />
                            </svg>
                        </div>
                        {{-- A recusa de uma leitura já aparece no aviso acima --}}
                        @unless($scanNotice)
                            <x-input-error :messages="$errors->get('qrCodeInput')" class="mt-2" />
                        @endunless
                    </div>
                    
                    <div class="flex gap-2 w-full md:w-auto">
                        <x-secondary-button x-on:click="startScan" class="justify-center w-full md:w-auto">
                            <svg class="w-5 h-5 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            {{ __('Câmera') }}
                        </x-secondary-button>

                        <x-primary-button type="submit" class="w-full md:w-auto flex justify-center">
                            {{ __('Encontrar') }}
                        </x-primary-button>
                    </div>
                </form>
                @endcan
            </div>
        </div>
        @endif

        <!-- Scanner Modal -->
        <x-modal name="qr-scanner" title="Escanear QR Code" maxWidth="lg">
            <div class="space-y-4 p-6">
                <div x-show="scanning" class="empty:hidden">
                    @include('livewire.inventory.partials.scan-notice', ['place' => 'leitor'])
                </div>

                <div x-show="erro" style="display: none">
                    <x-ui.alert type="error"><span x-text="erro"></span></x-ui.alert>
                </div>

                <div wire:ignore id="reader" class="w-full overflow-hidden rounded-md"></div>
                <div wire:ignore id="reader-arquivo" class="hidden"></div>
                <div wire:ignore id="reader-releitura" class="hidden"></div>

                <p x-show="ligada" style="display: none" class="text-center text-sm text-gray-600">{{ __('Câmera ligada: aponte para a etiqueta. Ela continua pronta para o próximo item.') }}</p>

                <div class="flex flex-wrap justify-center gap-3">
                    <div x-show="! ligada">
                        <x-primary-button type="button" x-on:click="ligar" x-bind:disabled="ligando">{{ __('Permitir câmera') }}</x-primary-button>
                    </div>
                    <x-ui.file-button accept="image/*" x-on:change="lerImagem($event)">{{ __('Ler de uma imagem') }}</x-ui.file-button>
                    <x-secondary-button x-on:click="$dispatch('close')">{{ __('Fechar') }}</x-secondary-button>
                </div>
            </div>
        </x-modal>

        <script>
            function inventoryScanner() {
                // Fora do estado do Alpine: o leitor não pode virar objeto reativo
                let leitor = null;
                let ultimo = null;
                let vistoEm = 0;
                let registrando = false;
                let fechamentos = 0;
                let normalEm = 0;

                const semBiblioteca = 'O leitor não carregou. Confira a conexão ou digite o código no campo.';
                const causa = (falha) => {
                    if (/NotAllowedError|SecurityError/.test(falha)) return 'A câmera foi bloqueada. Libere o acesso nas permissões do navegador ou digite o código no campo.';
                    if (/NotFoundError|OverconstrainedError/.test(falha)) return 'Nenhuma câmera encontrada neste aparelho. Digite o código no campo.';
                    if (/NotReadableError|AbortError/.test(falha)) return 'A câmera está em uso por outro programa. Feche-o e tente de novo ou digite o código no campo.';

                    return 'Não foi possível ligar a câmera. Tente de novo ou digite o código no campo.';
                };

                return {
                    scanning: false,
                    ligando: false,
                    ligada: false,
                    erro: '',

                    startScan() {
                        this.scanning = true;
                        this.erro = '';
                        ultimo = null;
                        this.$dispatch('open-modal', 'qr-scanner');
                    },

                    async ligar() {
                        if (this.ligando || this.ligada) return;
                        this.erro = '';

                        if (! window.isSecureContext) {
                            this.erro = 'A câmera só funciona em endereço seguro (HTTPS). Abra o sistema por https ou digite o código no campo.';
                            return;
                        }

                        if (! navigator.mediaDevices?.getUserMedia) {
                            this.erro = 'Este navegador não dá acesso à câmera. Digite o código no campo.';
                            return;
                        }

                        this.ligando = true;
                        let Html5Qrcode;

                        try {
                            ({ Html5Qrcode } = await window.loadQrScanner());
                        } catch {
                            this.erro = semBiblioteca;
                            this.ligando = false;
                            return;
                        }

                        const novo = new Html5Qrcode('reader');

                        try {
                            // O modal pode ter sido fechado enquanto a biblioteca carregava
                            if (! this.scanning) return;

                            const quadrado = (largura, altura) => {
                                const lado = Math.max(50, Math.floor(Math.min(largura, altura) * 0.8));

                                return { width: lado, height: lado };
                            };

                            await novo.start({ facingMode: 'environment' }, { fps: 10, qrbox: quadrado }, (codigo) => { normalEm = Date.now(); this.lido(codigo); }, () => {});

                            // ...ou enquanto o navegador pedia a permissão
                            if (! this.scanning) {
                                await novo.stop();
                                return;
                            }

                            leitor = novo;
                            this.ligada = true;
                            this.reler(novo);
                        } catch (falha) {
                            this.erro = causa(String(falha));
                        } finally {
                            this.ligando = false;
                        }
                    },

                    // Enquanto a leitura normal não acha nada, relê um quadro por vez com os giros. A pausa
                    // é curta: a etiqueta parada precisa ser revista antes dos 3000 ms de lido().
                    async reler(daCamera) {
                        const ligada = () => leitor === daCamera;

                        while (ligada()) {
                            await new Promise((pronto) => setTimeout(pronto, 250));
                            const video = document.querySelector('#reader video');
                            if (! ligada() || ! video || Date.now() - normalEm < 1000) continue;

                            try {
                                const codigo = await window.relerComGiros(video, 'reader-releitura', ligada);
                                if (codigo && ligada()) this.lido(codigo);
                            } catch (falha) {
                                console.warn('Releitura não rodou', falha);
                            }
                        }
                    },

                    // A etiqueta parada na frente da câmera é lida várias vezes por segundo: só conta de
                    // novo a que saiu do quadro e voltou.
                    lido(codigo) {
                        const agora = Date.now();

                        if (codigo === ultimo && agora - vistoEm < 3000) {
                            vistoEm = agora;
                            return;
                        }

                        if (registrando) return;

                        ultimo = codigo;
                        vistoEm = agora;
                        this.registrar(codigo);
                    },

                    async registrar(codigo) {
                        registrando = true;
                        this.erro = '';

                        try {
                            await this.$wire.findAsset(codigo);
                        } catch {
                            ultimo = null;
                            this.erro = 'A leitura não foi registrada. Confira a conexão e leia de novo.';
                        } finally {
                            registrando = false;
                        }
                    },

                    async lerImagem(evento) {
                        const arquivo = evento.target.files[0];
                        // Sem isto, escolher o mesmo arquivo outra vez não faz nada
                        evento.target.value = '';
                        if (! arquivo) return;

                        this.erro = '';
                        let Html5Qrcode;

                        try {
                            ({ Html5Qrcode } = await window.loadQrScanner());
                        } catch {
                            this.erro = semBiblioteca;
                            return;
                        }

                        const antes = fechamentos;
                        let codigo;

                        try {
                            codigo = await new Html5Qrcode('reader-arquivo').scanFile(arquivo, false);
                        } catch {
                            try {
                                codigo = await window.relerComGiros(await createImageBitmap(arquivo), 'reader-arquivo', () => fechamentos === antes);
                            } catch {
                                codigo = null;
                            }

                            // O leitor foi fechado enquanto a releitura rodava
                            if (fechamentos !== antes) return;
                        }

                        if (! codigo) {
                            this.erro = 'Não foi encontrado um código nesta imagem. Use uma foto nítida da etiqueta ou digite o código no campo.';
                            return;
                        }

                        await this.registrar(codigo);
                    },

                    stopScan() {
                        fechamentos++;
                        this.scanning = false;
                        this.ligada = false;
                        const atual = leitor;
                        leitor = null;
                        atual?.stop().then(() => atual.clear()).catch((falha) => console.warn('Leitor não desligou', falha));
                    },

                    destroy() {
                        this.stopScan();
                    },
                }
            }
        </script>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <!-- Pendentes -->
            <div class="flex flex-col bg-white shadow sm:rounded-lg">
                <div class="p-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
                    <div class="flex items-center space-x-2">
                        @if($inventory->status !== 'Concluído')
                        @can('update', $inventory)
                        <label class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center">
                            <input type="checkbox" wire:model.live="selectAllPending" aria-label="Selecionar todos os pendentes" class="w-4 h-4 text-fab-blue border-gray-300 rounded focus:ring-fab-blue">
                        </label>
                        @endcan
                        @endif
                        <h2 class="text-lg font-medium text-red-600">Pendentes ({{ $pendingAssets->count() }})</h2>
                    </div>
                    @if($selectedPending && $inventory->status !== 'Concluído')
                    @can('update', $inventory)
                    <x-secondary-button wire:click="bulkFind">
                        Marcar Selecionados ({{ count($selectedPending) }})
                    </x-secondary-button>
                    @endcan
                    @endif
                </div>
                <div class="flex-1 overflow-y-auto max-h-[500px] p-2 md:p-0">
                    <x-ui.table>
                        @forelse($pendingAssets as $asset)
                        <tr wire:key="pending-{{ $asset->id }}" class="hover:bg-gray-50">
                            <x-ui.td>
                                <label class="flex min-h-11 items-center space-x-3 cursor-pointer">
                                    @if($inventory->status !== 'Concluído')
                                    @can('update', $inventory)
                                    <input type="checkbox" wire:model.live="selectedPending" value="{{ $asset->id }}" class="w-4 h-4 text-fab-blue border-gray-300 rounded focus:ring-fab-blue">
                                    @endcan
                                    @endif
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $asset->name }}</p> <x-ui.demo-badge :record="$asset" />
                                        <p class="text-xs text-gray-500 font-mono">{{ $asset->qr_code ?? $asset->serial_number }}</p>
                                    </div>
                                </label>
                            </x-ui.td>
                        </tr>
                        @empty
                        <x-ui.empty-row :colspan="1" message="Nenhum item pendente." />
                        @endforelse
                    </x-ui.table>
                </div>
            </div>

            <!-- Conferidos -->
            <div class="flex flex-col bg-white shadow sm:rounded-lg">
                <div class="p-4 border-b border-gray-200 bg-gray-50 flex justify-between items-center">
                    <div class="flex items-center space-x-2">
                        @if($inventory->status !== 'Concluído')
                        @can('update', $inventory)
                        <label class="inline-flex min-h-11 min-w-11 shrink-0 items-center justify-center">
                            <input type="checkbox" wire:model.live="selectAllFound" aria-label="Selecionar todos os conferidos" class="w-4 h-4 text-fab-blue border-gray-300 rounded focus:ring-fab-blue">
                        </label>
                        @endcan
                        @endif
                        <h2 class="text-lg font-medium text-green-600">Conferidos ({{ $foundAssets->count() }})</h2>
                    </div>
                    @if($selectedFound && $inventory->status !== 'Concluído')
                    @can('update', $inventory)
                    <x-secondary-button wire:click="bulkRemove">
                        Remover Selecionados ({{ count($selectedFound) }})
                    </x-secondary-button>
                    @endcan
                    @endif
                </div>
                <div class="flex-1 overflow-y-auto max-h-[500px] p-2 md:p-0">
                    <x-ui.table>
                        @forelse($foundAssets as $asset)
                        <tr wire:key="found-{{ $asset->id }}" class="hover:bg-gray-50">
                            <x-ui.td>
                                <label class="flex min-h-11 items-center space-x-3 cursor-pointer">
                                    @if($inventory->status !== 'Concluído')
                                    @can('update', $inventory)
                                    <input type="checkbox" wire:model.live="selectedFound" value="{{ $asset->id }}" class="w-4 h-4 text-fab-blue border-gray-300 rounded focus:ring-fab-blue">
                                    @endcan
                                    @endif
                                    <div>
                                        <p class="font-medium text-gray-900">{{ $asset->name }}</p> <x-ui.demo-badge :record="$asset" />
                                        <p class="text-xs text-gray-500 font-mono">{{ $asset->qr_code ?? $asset->serial_number }}</p>
                                    </div>
                                </label>
                            </x-ui.td>
                        </tr>
                        @empty
                        <x-ui.empty-row :colspan="1" message="Nenhum item conferido." />
                        @endforelse
                    </x-ui.table>
                </div>
            </div>

            <!-- Não Catalogados -->
            <div class="flex flex-col bg-white shadow sm:rounded-lg">
                <div class="p-4 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-lg font-medium text-gray-900">Não Catalogados ({{ $uncataloguedItems->count() }})</h2>
                </div>
                <div class="flex-1 overflow-y-auto max-h-[400px] p-2 md:p-0">
                    <x-ui.table>
                        @forelse($uncataloguedItems as $item)
                        <tr wire:key="uncatalogued-{{ $item['id'] }}" class="group">
                            <x-ui.td>
                                @if($editingUncataloguedId === $item['id'])
                                    <form wire:submit.prevent="updateUncatalogued" class="flex items-center gap-1">
                                        <x-text-input wire:model="editingDescription" class="w-full min-w-0 text-sm py-1" />
                                        <x-ui.icon-button label="Salvar" type="submit">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" /></svg>
                                        </x-ui.icon-button>
                                        <x-ui.icon-button label="Cancelar" wire:click="cancelEditUncatalogued">
                                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                        </x-ui.icon-button>
                                    </form>
                                @else
                                    <p class="text-sm text-gray-900">{{ $item['description'] }}</p> <x-ui.demo-badge :record="$item" />
                                    <p class="text-xs text-gray-500 italic">
                                        {{ __('Encontrado em: ') }} {{ \Carbon\Carbon::parse($item['created_at'])->format('d/m/Y') }}
                                        @if(isset($item['creator_name']))
                                            by {{ $item['creator_name'] }}
                                        @endif
                                    </p>
                                @endif
                            </x-ui.td>
                            @if($inventory->status !== 'Concluído' && $editingUncataloguedId !== $item['id'])
                            <x-ui.td actions class="md:opacity-0 md:group-hover:opacity-100 focus-within:opacity-100 transition">
                                @can('update', $item)
                                <x-ui.icon-button label="Editar item" wire:click="editUncatalogued({{ $item['id'] }})">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                                </x-ui.icon-button>
                                @endcan

                                @can('delete', $item)
                                <x-ui.icon-button label="Excluir item" danger wire:click="confirmRemoveUncatalogued({{ $item['id'] }})">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                </x-ui.icon-button>
                                @endcan
                            </x-ui.td>
                            @endif
                        </tr>
                        @empty
                        <x-ui.empty-row :colspan="2" message="Nenhum item extra." />
                        @endforelse
                    </x-ui.table>
                </div>
                <div class="p-4 border-t border-gray-200">
                    @if($inventory->status !== 'Concluído')
                    @can('update', $inventory)
                    <form wire:submit.prevent="addUncatalogued" class="flex items-center space-x-2">
                        <x-text-input wire:model="uncataloguedDescription" type="text" class="flex-1 text-sm" placeholder="Descrever item extra..." />
                        <x-secondary-button type="submit">
                            {{ __('Adicionar') }}
                        </x-secondary-button>
                    </form>
                    @endcan
                    @endif
                </div>
            </div>
        </div>

        <!-- Footer / Observation -->
        <div class="mt-8 bg-white shadow sm:rounded-lg">
            <div class="p-6">
                <div class="mb-4">
                    <x-input-label for="notes" :value="__('Observações de Auditoria')" />
                    <x-textarea wire:model="notes" id="notes" rows="4" class="mt-1 block w-full" :disabled="$inventory->status === 'Concluído'" />
                    <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                </div>
                @if(session()->has('message'))
                    <x-ui.alert type="success" class="mb-4">{{ session('message') }}</x-ui.alert>
                @endif
                @if($inventory->status !== 'Concluído')
                <div class="flex flex-wrap justify-end gap-3">
                    @can('update', $inventory)
                    <x-secondary-button wire:click="saveNotes">{{ __('Salvar Observações') }}</x-secondary-button>
                    <x-primary-button type="button" wire:click="openFinalizeModal">
                        {{ __('Finalizar Inventário') }}
                    </x-primary-button>
                    @endcan
                </div>
                @endif
            </div>
        </div>
    </div>

    <x-confirm-modal id="reopen-modal" title="Reabrir Inventário" message="Por favor, informe uma justificativa para reabrir este inventário.">
        <x-slot name="body">
            <x-input-label for="justification" value="{{ __('Justificativa') }}" class="sr-only" />
            <x-textarea wire:model="reopenJustification" id="justification" class="w-full" placeholder="{{ __('Motivo da reabertura...') }}" />
            <x-input-error :messages="$errors->get('reopenJustification')" class="mt-2" />
        </x-slot>
        <x-primary-button type="button" wire:click="confirmReopen" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Confirmar Reabertura') }}</x-primary-button>
    </x-confirm-modal>

    <x-confirm-modal id="finalize-modal" title="Confirmar Finalização de Inventário" message="Ao finalizar, este inventário será marcado como concluído e não poderá mais ser editado sem uma reabertura formal." cancelText="Continuar Conferência" confirmColor="green">
        <x-slot name="body">
            <div class="p-4 bg-gray-50 rounded-md border border-gray-200">
                <h2 class="text-sm font-bold text-gray-700 uppercase mb-2">{{ __('Resumo da Conferência') }}</h2>
                <div class="grid grid-cols-3 gap-4 text-center">
                    <div class="p-2">
                        <p class="text-xs text-gray-500">{{ __('Conferidos') }}</p>
                        <p class="text-lg font-bold text-green-600">{{ $foundAssets->count() }}</p>
                    </div>
                    <div class="p-2">
                        <p class="text-xs text-gray-500">{{ __('Pendentes') }}</p>
                        <p class="text-lg font-bold text-red-600">{{ $pendingAssets->count() }}</p>
                    </div>
                    <div class="p-2">
                        <p class="text-xs text-gray-500">{{ __('Extras') }}</p>
                        <p class="text-lg font-bold text-fab-blue">{{ $uncataloguedItems->count() }}</p>
                    </div>
                </div>
            </div>
        </x-slot>
        <x-primary-button type="button" wire:click="finalize" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Sim, Finalizar Agora') }}</x-primary-button>
    </x-confirm-modal>

    <x-confirm-modal id="remove-item-modal" title="Excluir item" message="Tem certeza que deseja excluir este item não catalogado?">
        <x-danger-button type="button" wire:click="removeUncatalogued({{ (int) $confirmingUncatalogued }})" class="w-full justify-center sm:ml-3 sm:w-auto">Excluir</x-danger-button>
    </x-confirm-modal>
</div>
