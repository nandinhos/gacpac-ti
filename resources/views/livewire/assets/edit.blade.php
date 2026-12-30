<div>
    <x-ui.page-header :title="__('Detalhamento do Ativo')" :subtitle="$asset->name.' · '.$asset->qr_code.($asset->serial_number ? ' · S/N: '.$asset->serial_number : '')">
        <x-slot name="actions">
            @if($asset->is_modified)
                <x-ui.badge color="orange">Modificado</x-ui.badge>
            @endif
            @can('view', $asset)
                <x-secondary-button :href="route('assets.sheet', $asset)" target="_blank" rel="noopener">{{ __('Ficha em PDF') }}</x-secondary-button>
            @endcan
            @can('assets.correct')
                <x-secondary-button :href="route('assets.correction', $asset)">{{ __('Corrigir dado oficial') }}</x-secondary-button>
            @endcan
            @if(! $asset->isDischarged() && auth()->user()->can('delete', $asset))
                <x-secondary-button :href="route('assets.discharge', $asset)">{{ __('Descarregar') }}</x-secondary-button>
            @endif
            <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
        </x-slot>
    </x-ui.page-header>


    <div class="space-y-6">

            @can('view', $asset)
                <x-ui.card>
                    <div class="flex flex-wrap items-center gap-4">
                        <img id="qr-etiqueta" src="{{ $labelQr }}" alt="QR Code da etiqueta: {{ $asset->labelCode() }}" class="h-32 w-32 shrink-0">
                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-gray-500">{{ __('Etiqueta') }}</p>
                            <p class="break-words text-gray-900">{{ $asset->name }}</p>
                            <p class="break-all font-mono text-lg font-semibold text-gray-900">{{ $asset->labelCode() }}</p>
                        </div>
                        <x-secondary-button :href="route('assets.label', $asset)" target="_blank" rel="noopener">{{ __('Imprimir etiqueta') }}</x-secondary-button>
                    </div>
                </x-ui.card>
            @endcan

            @if (session()->has('message'))
                <div x-data="{ show: true }" x-show="show" @unless(str_contains(session('message'), 'reimprima')) x-init="setTimeout(() => show = false, 4000)" @endunless
                 x-transition:leave="transition ease-in duration-300"
                 x-transition:leave-start="opacity-100 translate-y-0"
                 x-transition:leave-end="opacity-0 -translate-y-2">
                <x-ui.alert type="success" class="flex items-center justify-between gap-2">
                    <span>{{ session('message') }}</span>
                    <x-ui.icon-button label="Fechar" x-on:click="show = false">
                        <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd" />
                        </svg>
                    </x-ui.icon-button>
                </x-ui.alert>
            </div>
            @endif

            @if($asset->isDischarged())
                <x-ui.alert type="warning">
                    <p class="font-semibold">{{ __('Ativo descarregado') }} <x-ui.demo-badge :record="$discharge ?? $asset" /></p>
                    @if($discharge)
                        <p class="mt-1">{{ $discharge->reason->label() }} · {{ $discharge->created_at->format('d/m/Y H:i') }} · {{ $discharge->author->name }}</p>
                        <p class="mt-1 break-words">{{ $discharge->justification }}</p>
                        @if($released = $discharge->releasedNumbers())
                            <p class="mt-1 break-words">{{ __('Números liberados:') }} {{ $released }}</p>
                        @endif
                        <p class="mt-1">
                            {{ __('Documento:') }}
                            @if(auth()->user()->canAny(['assets.delete', 'audit.view']))
                                <a href="{{ route('asset-discharges.document', $discharge) }}" target="_blank" rel="noopener" class="break-all font-medium underline">{{ $discharge->document_name }}</a>
                            @else
                                {{ __('anexado') }}
                            @endif
                        </p>
                        @include('livewire.custody.partials.document-hash', ['document' => $discharge])
                    @else
                        <p class="mt-1">{{ __('Baixado antes de a descarga exigir motivo, justificativa e documento.') }}</p>
                    @endif
                </x-ui.alert>
            @endif

            <!-- Tabs Navigation -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="border-b border-gray-200">
                    <nav aria-label="Seções do ativo" class="flex flex-wrap -mb-px">
                        @can('update', $asset)
                        <button type="button" wire:click="$set('activeTab', 'dados')"
                                @if($activeTab === 'dados') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $activeTab === 'dados' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <svg class="w-4 h-4 inline-block mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            {{ __('Dados do Ativo') }}
                        </button>

                        <button type="button" wire:click="$set('activeTab', 'fotos')"
                                @if($activeTab === 'fotos') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $activeTab === 'fotos' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <svg class="w-4 h-4 inline-block mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" />
                            </svg>
                            {{ __('Fotos') }}
                            <x-ui.badge :color="$assetPhotos->count() > 0 ? 'blue' : 'gray'" class="ml-1">{{ $assetPhotos->count() }}</x-ui.badge>
                        </button>

                        @can('viewAny', \App\Models\MaintenanceRecord::class)
                        <button type="button" wire:click="$set('activeTab', 'manutencao')"
                                @if($activeTab === 'manutencao') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $activeTab === 'manutencao' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            <svg class="w-4 h-4 inline-block mr-1 -mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.066 2.573c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.573 1.066c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.066-2.573c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            {{ __('Manutenções') }}
                            <x-ui.badge :color="$maintenanceCount > 0 ? 'blue' : 'gray'" class="ml-1">{{ $maintenanceCount }}</x-ui.badge>
                        </button>
                        @endcan
                        @endcan

                        @if($asset->isComputer())
                        <button type="button" wire:click="$set('activeTab', 'configuracao')"
                                @if($activeTab === 'configuracao') aria-current="page" @endif
                                class="px-6 py-3 border-b-2 font-medium text-sm transition-colors duration-200 {{ $activeTab === 'configuracao' ? 'border-fab-blue text-fab-blue' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                            {{ __('Configuração') }}
                        </button>
                        @endif
                    </nav>
                </div>

                <!-- Tab: Dados do Ativo -->
                @if($activeTab === 'dados')
                <div class="p-6 text-gray-900">
                    <form wire:submit="save" class="space-y-6">
                        <!-- Dados oficiais: preenchidos, são só leitura (a trava é do modelo) -->
                        <fieldset class="rounded-md border border-gray-200 p-4">
                            <legend class="px-2 text-sm font-semibold text-fab-blue">{{ __('Dados do sistema oficial') }}</legend>
                            <p class="mb-4 text-sm text-gray-500">{{ __('Depois de preenchidos, não mudam. O que ficou em branco pode ser preenchido uma vez.') }}</p>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                @foreach([
                                    'name' => 'Nome do Ativo / Descrição',
                                    'qr_code' => 'Código QR',
                                    'brand' => 'Marca',
                                    'model' => 'Modelo',
                                    'serial_number' => 'Número de Série',
                                    'patrimony_number' => 'BMP (patrimônio)',
                                ] as $field => $label)
                                    @php($readonly = filled($asset->{$field}) || ($asset->isDischarged() && in_array($field, \App\Models\Asset::UNIQUE_NUMBERS, true)))
                                    <div wire:key="official-{{ $field }}">
                                        <x-input-label :for="$field" :value="__($label)" />
                                        <x-text-input wire:model="{{ $field }}" :id="$field" type="text"
                                            :readonly="$readonly"
                                            @class(['block mt-1 w-full', 'bg-gray-50' => $readonly]) />
                                        <x-input-error :messages="$errors->get($field)" class="mt-2" />
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>

                        <!-- Classification & Status -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="category_id" :value="__('Categoria')" />
                                <x-select wire:model="category_id" id="category_id" class="block mt-1 w-full" required>
                                    <option value="">{{ __('Selecione uma Categoria') }}</option>
                                    @foreach($categories as $categoryOption)
                                        <option value="{{ $categoryOption->id }}">{{ $categoryOption->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('category_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="type" :value="__('Tipo')" />
                                <x-select wire:model="type" id="type" class="block mt-1 w-full">
                                    @if(blank($asset->type))
                                        <option value="">{{ __('Não informado') }}</option>
                                    @endif
                                    @foreach($types as $typeOption)
                                        <option value="{{ $typeOption }}">{{ $typeOption }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('type')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="status" :value="__('Status')" />
                                <x-select wire:model="status" id="status" class="block mt-1 w-full">
                                    @foreach($statuses as $statusOption)
                                        <option value="{{ $statusOption->value }}">{{ $statusOption->label() }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('status')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="condition" :value="__('Condição')" />
                                <x-select wire:model="condition" id="condition" class="block mt-1 w-full">
                                    @foreach($conditions as $conditionOption)
                                        <option value="{{ $conditionOption }}">{{ $conditionOption }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('condition')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Location -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-2 gap-6">
                            <div>
                                <x-input-label for="sector_id" :value="__('Setor')" />
                                <x-select wire:model="sector_id" id="sector_id" class="block mt-1 w-full">
                                    <option value="">{{ __('Selecione um Setor') }}</option>
                                    @foreach($sectors as $sector)
                                        <option value="{{ $sector->id }}">{{ $sector->name }}</option>
                                    @endforeach
                                </x-select>
                                <x-input-error :messages="$errors->get('sector_id')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="location" :value="__('Localização Específica (Sala/Mesa)')" />
                                <x-text-input wire:model="location" id="location" class="block mt-1 w-full" type="text" placeholder="Ex: Sala 101, Mesa 3" />
                                <x-input-error :messages="$errors->get('location')" class="mt-2" />
                            </div>
                        </div>

                        <!-- Financial & Notes -->
                        <div class="border-t pt-4 grid grid-cols-1 md:grid-cols-3 gap-6">
                            <div>
                                <x-input-label for="acquisition_date" :value="__('Data de Aquisição')" />
                                <x-text-input wire:model="acquisition_date" id="acquisition_date" class="block mt-1 w-full" type="date" />
                                <x-input-error :messages="$errors->get('acquisition_date')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="warranty_expiry" :value="__('Expiração da Garantia')" />
                                <x-text-input wire:model="warranty_expiry" id="warranty_expiry" class="block mt-1 w-full" type="date" />
                                <x-input-error :messages="$errors->get('warranty_expiry')" class="mt-2" />
                            </div>

                            <div>
                                <x-input-label for="purchase_value" :value="__('Valor de Compra (R$)' )" />
                                <x-text-input wire:model="purchase_value" id="purchase_value" class="block mt-1 w-full" type="number" step="0.01" />
                                <x-input-error :messages="$errors->get('purchase_value')" class="mt-2" />
                            </div>

                            <div class="md:col-span-2">
                                <x-input-label for="notes" :value="__('Observações')" />
                                <x-textarea wire:model="notes" id="notes" class="block mt-1 w-full" />
                                <x-input-error :messages="$errors->get('notes')" class="mt-2" />
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-4 pt-4 border-t">
                            <x-secondary-button :href="route('assets.index')">{{ __('Cancelar') }}</x-secondary-button>
                            <x-primary-button>{{ __('Salvar') }}</x-primary-button>
                        </div>
                    </form>

                    @if($corrections->total() > 0)
                        <section class="mt-8 border-t pt-4">
                            <h2 class="mb-3 text-sm font-semibold text-fab-blue">{{ __('Histórico de correções') }}</h2>
                            <x-ui.table>
                                <x-slot name="head">
                                    <x-ui.th>Data e autor</x-ui.th>
                                    <x-ui.th>Alteração</x-ui.th>
                                    <x-ui.th>Justificativa</x-ui.th>
                                    <x-ui.th>Documento</x-ui.th>
                                </x-slot>
                                @foreach($corrections as $correction)
                                    <tr wire:key="correcao-{{ $correction->id }}">
                                        <x-ui.td label="Data e autor">
                                            {{ $correction->created_at->format('d/m/Y H:i') }}<br>{{ $correction->author->name }}
                                            <x-ui.demo-badge :record="$correction" />
                                        </x-ui.td>
                                        <x-ui.td label="Alteração">
                                            @foreach($correction->corrected_fields as $field => $change)
                                                <div class="break-words">
                                                    <span class="font-medium text-gray-700">{{ $correctionLabels[$field] ?? $field }}:</span>
                                                    {{ $change['old'] ?? '(vazio)' }} → {{ $change['new'] ?? '(vazio)' }}
                                                </div>
                                            @endforeach
                                        </x-ui.td>
                                        <x-ui.td label="Justificativa" class="break-words">{{ $correction->justification }}</x-ui.td>
                                        <x-ui.td label="Documento">
                                            @canany(['assets.correct', 'audit.view'])
                                                <a href="{{ route('asset-corrections.document', $correction) }}" target="_blank" rel="noopener" class="break-all text-fab-blue underline">{{ $correction->document_name }}</a>
                                            @else
                                                {{ __('Anexado') }}
                                            @endcanany
                                        </x-ui.td>
                                    </tr>
                                @endforeach
                            </x-ui.table>
                            <div class="mt-4">{{ $corrections->links() }}</div>
                        </section>
                    @endif
                </div>
                @endif

                @if($activeTab === 'configuracao' && $asset->isComputer())
                    @can('view', $asset)
                    <div class="p-6">
                        <livewire:assets.configuration :asset="$asset" />
                    </div>
                    @endcan
                @endif

                @if($activeTab === 'manutencao')
                    @can('viewAny', \App\Models\MaintenanceRecord::class)
                    <div class="p-6">
                        <livewire:maintenance.index :asset="$asset" :isEmbedded="true" />
                    </div>
                    @endcan
                @endif

                <!-- Tab: Fotos -->
                @if($activeTab === 'fotos')
                <div class="p-6 space-y-8">

                    {{-- Flash message --}}
                    @if (session()->has('photo-message'))
                        <div x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)"
                             x-transition:leave="transition ease-in duration-300"
                             x-transition:leave-start="opacity-100 translate-y-0"
                             x-transition:leave-end="opacity-0 -translate-y-2">
                            <x-ui.alert type="success">{{ session('photo-message') }}</x-ui.alert>
                        </div>
                    @endif

                    {{-- Upload Section --}}
                    <div>
                        <form wire:submit="savePhotos">
                            <div
                                x-data="{
                                    uploading: false,
                                    progress: 0,
                                    dragging: false,
                                    fileError: '',
                                    campo: 'uploadPhotos',
                                    lotes: 0,
                                    maxSizeMB: 10,
                                    allowedTypes: ['image/jpeg', 'image/png', 'image/webp'],
                                    validateFiles(input) {
                                        this.fileError = '';
                                        var files = input.files;
                                        if (!files.length) return true;
                                        for (var i = 0; i < files.length; i++) {
                                            var file = files[i];
                                            if (!this.allowedTypes.includes(file.type)) {
                                                this.fileError = 'O arquivo \'' + file.name + '\' tem formato inválido. Use JPG, PNG ou WEBP.';
                                                input.value = '';
                                                return false;
                                            }
                                            if (file.size > this.maxSizeMB * 1024 * 1024) {
                                                var sizeMB = (file.size / 1024 / 1024).toFixed(1);
                                                this.fileError = 'O arquivo \'' + file.name + '\' tem ' + sizeMB + ' MB. O máximo permitido é ' + this.maxSizeMB + ' MB.';
                                                input.value = '';
                                                return false;
                                            }
                                        }
                                        return true;
                                    },
                                    enviar(input) {
                                        this.campo = input.id;
                                        if (! this.validateFiles(input)) return;
                                        {{-- O envio por JavaScript não emite os eventos do Livewire, que travam o botão (carregamento.js) --}}
                                        const detail = { id: this.$wire.$id, property: 'uploadPhotos' };
                                        {{-- Sempre do mesmo campo: com lotes da galeria e da câmera, o fim sai onde o início saiu --}}
                                        const avisa = (evento) => this.$refs.arquivos.dispatchEvent(new CustomEvent('livewire-upload-' + evento, { bubbles: true, detail }));
                                        const termina = () => { if (--this.lotes === 0) avisa('finish'); };
                                        this.lotes++;
                                        avisa('start');
                                        this.$wire.$uploadMultiple('uploadPhotos', [...input.files],
                                            () => termina(),
                                            {{-- A falha é avisada já no lote que falhou, mesmo com outro ainda subindo --}}
                                            () => { this.fileError = 'Falha no upload. Verifique o tamanho do arquivo e tente novamente.'; termina(); },
                                            (event) => { this.progress = event.detail.progress; }
                                        );
                                    }
                                }"
                                x-on:livewire-upload-start="uploading = true"
                                x-on:livewire-upload-finish="uploading = false; progress = 0"
                                x-on:livewire-upload-cancel="uploading = false"
                                x-on:livewire-upload-progress="progress = $event.detail.progress"
                                class="space-y-4"
                            >
                                {{-- Drop Zone --}}
                                <label for="uploadPhotos"
                                       x-on:dragover.prevent="dragging = true"
                                       x-on:dragleave.prevent="dragging = false"
                                       x-on:drop.prevent="
                                           dragging = false;
                                           if (! uploading && $event.dataTransfer.files.length) {
                                               $refs.arquivos.files = $event.dataTransfer.files;
                                               $refs.arquivos.dispatchEvent(new Event('change'));
                                           }
                                       "
                                       :class="dragging ? 'border-fab-blue bg-blue-100 ring-2 ring-fab-blue' : 'border-gray-300 bg-white hover:border-fab-blue hover:bg-gray-50'"
                                       class="relative flex flex-col items-center justify-center w-full py-8 border-2 border-dashed rounded-xl cursor-pointer transition-all duration-200">

                                    <div x-show="!uploading" class="flex flex-col items-center gap-2">
                                        <div class="p-3 rounded-full bg-blue-50">
                                            <svg class="w-8 h-8 text-fab-blue" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 16.5V9.75m0 0l3 3m-3-3l-3 3M6.75 19.5a4.5 4.5 0 01-1.41-8.775 5.25 5.25 0 0110.233-2.33 3 3 0 013.758 3.848A3.752 3.752 0 0118 19.5H6.75z" />
                                            </svg>
                                        </div>
                                        <div class="text-center">
                                            <p class="text-sm text-gray-600">
                                                <span class="font-semibold text-fab-blue">Escolher da galeria</span>
                                                ou arraste arquivos aqui
                                            </p>
                                            <p class="text-xs text-gray-400 mt-1">JPG, JPEG, PNG ou WEBP &mdash; máx. 10 MB por arquivo</p>
                                        </div>
                                    </div>

                                    {{-- Upload Progress --}}
                                    <div x-show="uploading" x-cloak class="w-full max-w-xs text-center">
                                        <div class="flex items-center justify-center gap-3 mb-2">
                                            <svg class="w-5 h-5 text-fab-blue animate-spin" fill="none" viewBox="0 0 24 24">
                                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                            </svg>
                                            <span class="text-sm font-medium text-gray-600" x-text="'Processando... ' + progress + '%'"></span>
                                        </div>
                                        <div class="w-full bg-gray-200 rounded-full h-2 overflow-hidden">
                                            <div class="bg-fab-blue h-2 rounded-full transition-all duration-300 ease-out"
                                                 :style="'width: ' + progress + '%'"></div>
                                        </div>
                                    </div>

                                    <input id="uploadPhotos" x-ref="arquivos" type="file" multiple
                                           accept="image/jpeg,image/png,image/webp" class="sr-only"
                                           x-on:change="enviar($el)" />
                                </label>

                                <x-ui.file-button id="uploadPhotos_camera" accept="image/*" capture="environment" multiple x-on:change="enviar($el)">Tirar foto</x-ui.file-button>

                                {{-- Erro de pré-validação (JS) --}}
                                <x-ui.alert type="error" x-show="fileError" x-cloak x-bind:data-erro="fileError ? campo : ''">
                                    <span x-text="fileError"></span>
                                </x-ui.alert>

                                {{-- Erros de validacao (backend) --}}
                                <x-input-error :messages="$errors->get('uploadPhotos')" x-bind:data-erro="campo" />
                                <x-input-error :messages="collect($errors->get('uploadPhotos.*'))->flatten()->all()" x-bind:data-erro="campo" />

                                {{-- Preview das fotos selecionadas --}}
                                @if($uploadPhotos && count($uploadPhotos) > 0)
                                <div class="bg-gray-50 rounded-xl p-4 border border-gray-200">
                                    <div class="flex items-center justify-between mb-3">
                                        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                            {{ count($uploadPhotos) }} {{ count($uploadPhotos) === 1 ? 'foto selecionada' : 'fotos selecionadas' }}
                                        </p>
                                        <span class="text-xs text-gray-400">Pronto para enviar</span>
                                    </div>
                                    <div class="flex flex-wrap gap-3">
                                        @foreach($uploadPhotos as $idx => $photo)
                                            @if($photo->isPreviewable())
                                            <div class="relative group" wire:key="preview-{{ $idx }}">
                                                <img src="{{ $photo->temporaryUrl() }}"
                                                     class="h-24 w-24 object-cover rounded-lg border-2 border-white shadow-sm" />
                                                <x-ui.icon-button label="Remover" danger wire:click="removePhoto({{ $idx }})" class="absolute -top-3 -right-3 bg-white shadow-md md:opacity-0 md:group-hover:opacity-100 md:focus:opacity-100">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                </x-ui.icon-button>
                                            </div>
                                            @endif
                                        @endforeach
                                    </div>
                                </div>
                                @endif

                                {{-- Caption + Submit --}}
                                <div class="flex items-end gap-3">
                                    <div class="flex-1">
                                        <x-input-label for="caption" :value="__('Legenda (opcional)')" />
                                        <x-text-input wire:model="caption" id="caption" class="block mt-1 w-full" type="text"
                                                      placeholder="Ex: Vista frontal do equipamento" />
                                    </div>
                                    <x-primary-button :disabled="! $photosReady" class="shrink-0 disabled:opacity-50 disabled:cursor-not-allowed">
                                        <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" />
                                        </svg>
                                        {{ __('Salvar Fotos') }}
                                    </x-primary-button>
                                </div>
                            </div>
                        </form>
                    </div>

                    {{-- Divider --}}
                    <div class="border-t border-gray-200"></div>

                    {{-- Gallery --}}
                    @if($assetPhotos->count() > 0)
                    <div>
                        <div class="flex items-center justify-between mb-5">
                            <h2 class="text-sm font-semibold text-gray-700 uppercase tracking-wider flex items-center gap-2">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A2.25 2.25 0 0022.5 18.75V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z" />
                                </svg>
                                {{ __('Galeria') }}
                            </h2>
                            <x-ui.badge>
                                {{ $assetPhotos->count() }} {{ $assetPhotos->count() === 1 ? 'foto' : 'fotos' }}
                            </x-ui.badge>
                        </div>

                        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-5">
                            @foreach($assetPhotos as $photo)
                            <div wire:key="foto-{{ $photo->id }}" data-foto="{{ $photo->id }}" class="rounded-xl overflow-hidden bg-white border border-gray-200 shadow-sm hover:shadow-md transition-shadow duration-200
                                        {{ $photo->is_primary ? 'ring-2 ring-fab-blue ring-offset-2' : '' }}">

                                {{-- Image (click abre lightbox) --}}
                                <div class="group relative aspect-square overflow-hidden">
                                    <img src="{{ $photo->storage_url }}"
                                         alt="{{ $photo->caption ?: 'Foto do ativo' }}"
                                         class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                                         loading="lazy" />

                                    {{-- Primary Badge --}}
                                    <div class="absolute top-2.5 left-2.5 pointer-events-none flex gap-1">
                                        @if($photo->is_primary)
                                            <x-ui.badge color="blue">Principal</x-ui.badge>
                                        @endif
                                        @if($photo->moment)
                                            <x-ui.badge color="purple">{{ $photo->moment->label() }}</x-ui.badge>
                                        @endif
                                        @if($photo->annulled_at)
                                            <x-ui.badge color="red">Anulada</x-ui.badge>
                                        @endif
                                        <x-ui.demo-badge :record="$photo" />
                                    </div>

                                    {{-- Zoom icon --}}
                                    <div class="absolute top-2.5 right-2.5 pointer-events-none">
                                        <span class="inline-flex items-center justify-center w-7 h-7 rounded-full bg-black/40 backdrop-blur-sm text-white">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607zM10.5 7.5v6m3-3h-6" />
                                            </svg>
                                        </span>
                                    </div>

                                    <x-ui.icon-button :label="'Ampliar foto'.($photo->caption ? ': '.$photo->caption : '')"
                                        class="foco-por-dentro absolute inset-0 !h-full !w-full !rounded-none !rounded-t-[11px] hover:!bg-transparent"
                                        onclick="window.dispatchEvent(new CustomEvent('open-lightbox', { detail: { index: {{ $loop->index }} } }))" />
                                </div>

                                {{-- Footer: legenda + meta + ações --}}
                                <div class="px-3 py-2.5 border-t border-gray-100 space-y-2"
                                     x-data="{ editing: false, captionText: @js($photo->caption ?? '') }"
                                     x-on:caption-saved.window="if ($event.detail.id == {{ $photo->id }}) editing = false">

                                    {{-- Legenda editavel --}}
                                    <div class="min-h-[1rem]">
                                        <button type="button"
                                                x-show="!editing"
                                                x-on:click="editing = true; $nextTick(() => $refs.captionInput{{ $photo->id }}.focus())"
                                                class="w-full text-left text-xs font-medium text-gray-700 truncate hover:text-fab-blue transition-colors group/caption flex items-center gap-1"
                                                title="Clique para editar a legenda">
                                            <span class="truncate" x-text="captionText || 'Adicionar legenda...'"></span>
                                            <svg class="w-3 h-3 shrink-0 text-gray-300 group-hover/caption:text-fab-blue transition-colors" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L6.832 19.82a4.5 4.5 0 01-1.897 1.13l-2.685.8.8-2.685a4.5 4.5 0 011.13-1.897L16.863 4.487z" />
                                            </svg>
                                        </button>
                                        <div x-show="editing" x-cloak class="flex items-center gap-1">
                                            <x-text-input type="text"
                                                   x-ref="captionInput{{ $photo->id }}"
                                                   x-model="captionText"
                                                   x-on:keydown.enter="$el.nextElementSibling.click()"
                                                   x-on:keydown.escape="captionText = {{ \Illuminate\Support\Js::from($photo->caption ?? '') }}; editing = false"
                                                   class="w-full min-w-0 text-xs px-1.5 py-0.5"
                                                   placeholder="Digite a legenda..."
                                                   maxlength="255" />
                                            <x-ui.icon-button label="Salvar" x-bind:data-legenda="captionText" wire:click="updateCaption({{ $photo->id }}, $event.currentTarget.dataset.legenda)">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 12.75l6 6 9-13.5" />
                                                </svg>
                                            </x-ui.icon-button>
                                            <x-ui.icon-button label="Cancelar" x-on:click="captionText = {{ \Illuminate\Support\Js::from($photo->caption ?? '') }}; editing = false">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                </svg>
                                            </x-ui.icon-button>
                                        </div>
                                    </div>

                                    {{-- Data e tamanho --}}
                                    <div class="flex items-center gap-1.5 text-xs text-gray-400">
                                        <svg class="w-3 h-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        {{ $photo->uploaded_at?->format('d/m/Y H:i') }}
                                        @if($photo->file_size)
                                            <span class="text-gray-300">&middot;</span>
                                            {{ number_format($photo->file_size / 1024, 0) }} KB
                                        @endif
                                    </div>

                                    @if($photo->moment)
                                        <p class="text-xs text-gray-500 break-words">Evidência enviada por {{ $photo->author?->name ?? 'autor não informado' }}</p>
                                        @if($photo->annulled_at)
                                            <p class="text-xs text-gray-500 break-words">Anulada em {{ $photo->annulled_at->format('d/m/Y') }} por {{ $photo->annuller->name }}: {{ $photo->annulment_reason }}</p>
                                        @endif
                                    @endif

                                    {{-- Botões de ação --}}
                                    <div class="flex flex-wrap items-center gap-2 pt-1 border-t border-gray-100">
                                        @if(! $photo->is_primary && ! $photo->annulled_at)
                                        <x-secondary-button wire:click="setPrimary({{ $photo->id }})" class="flex-1 justify-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z" />
                                            </svg>
                                            Principal
                                        </x-secondary-button>
                                        @endif
                                        @if(! $photo->moment)
                                        <x-danger-button type="button" x-on:click="$dispatch('confirm-delete-photo', { id: {{ $photo->id }} })" class="flex-1 justify-center gap-1">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.74 9l-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 01-2.244 2.077H8.084a2.25 2.25 0 01-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 00-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 013.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 00-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 00-7.5 0" />
                                            </svg>
                                            Excluir
                                        </x-danger-button>
                                        @elseif(! $photo->annulled_at)
                                        <x-secondary-button type="button" wire:click="confirmAnnulPhoto({{ $photo->id }})" class="flex-1 justify-center">
                                            Anular
                                        </x-secondary-button>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @endforeach
                        </div>


                        {{-- Lightbox Component --}}
                        <x-photo-lightbox :photos="$assetPhotos" />
                    </div>
                    @else
                    {{-- Empty State --}}
                    <div class="text-center py-8">
                        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-gray-100 mb-4">
                            <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 15.75l5.159-5.159a2.25 2.25 0 013.182 0l5.159 5.159m-1.5-1.5l1.409-1.409a2.25 2.25 0 013.182 0l2.909 2.909M3.75 21h16.5A2.25 2.25 0 0022.5 18.75V5.25A2.25 2.25 0 0020.25 3H3.75A2.25 2.25 0 001.5 5.25v13.5A2.25 2.25 0 003.75 21z" />
                            </svg>
                        </div>
                        <h2 class="text-sm font-medium text-gray-900 mb-1">Nenhuma foto cadastrada</h2>
                        <p class="text-sm text-gray-500">Use o formulário acima para enviar as primeiras fotos deste ativo.</p>
                    </div>
                    @endif
                </div>
                @endif

            </div>
        </div>

    <div x-data="{ deletePhotoId: null }"
         x-on:confirm-delete-photo.window="deletePhotoId = $event.detail.id; $dispatch('open-confirm-delete-photo')">
        <x-confirm-modal
            id="delete-photo"
            title="Excluir foto"
            message="Tem certeza que deseja excluir esta foto? Esta ação não pode ser desfeita."
            cancelText="Cancelar"
        >
            <x-danger-button type="button" x-bind:data-id="deletePhotoId" wire:click="deletePhoto($event.currentTarget.dataset.id)" class="w-full justify-center sm:ml-3 sm:w-auto">
                Sim, excluir
            </x-danger-button>
        </x-confirm-modal>
    </div>

    <x-confirm-modal
        id="annul-photo"
        title="Anular foto"
        message="A foto de evidência não é excluída: continua visível, marcada como anulada."
    >
        <x-slot name="body">
            <x-input-label for="photo_annulment_reason" :value="__('Motivo da anulação')" />
            <x-textarea wire:model="annulmentReason" id="photo_annulment_reason" class="block mt-1 w-full" />
            <x-input-error :messages="$errors->get('annulmentReason')" class="mt-2" />
            @if($needsReplacement)
                <x-ui.photo-input model="replacement" label="Nova foto de depois" :files="$replacement" :multiple="false" class="mt-4"
                    hint="Esta é a única foto de depois do upgrade: envie outra no lugar." />
            @endif
        </x-slot>
        <x-danger-button type="button" wire:click="annulPhoto" wire:loading.attr="disabled" wire:target="replacement, annulPhoto" class="w-full justify-center sm:ml-3 sm:w-auto">
            {{ __('Anular foto') }}
        </x-danger-button>
    </x-confirm-modal>
</div>
