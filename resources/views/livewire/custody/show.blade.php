<div>
    <x-ui.page-header :title="__('Cautela').': '.$custodyLog->cautela_number">
        <x-slot name="actions">
            <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
            <x-primary-button :href="route('custody.print', $custodyLog)" target="_blank">
                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" /></svg>
                {{ __('Imprimir PDF') }}
            </x-primary-button>
        </x-slot>
    </x-ui.page-header>

    <div class="space-y-6">
        @if(session()->has('message'))
            <x-ui.alert type="success">{{ session('message') }}</x-ui.alert>
        @endif

        {{-- Informações Principais --}}
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            {{-- Header com Status --}}
            <div class="p-6 border-b border-gray-200">
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div>
                        <h2 class="text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Nº da Cautela') }}</h2>
                        <p class="text-lg font-semibold text-gray-900 font-mono">{{ $custodyLog->cautela_number }}</p>
                    </div>
                    <div>
                        <h2 class="text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Status') }}</h2>
                        <x-ui.badge :color="$custodyLog->checkin_date ? 'gray' : 'green'">{{ __($custodyLog->status) }}</x-ui.badge>
                    </div>
                    <div>
                        <h2 class="text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Data de Abertura') }}</h2>
                        <p class="text-gray-900">{{ $custodyLog->checkout_date ? $custodyLog->checkout_date->format('d/m/Y') : '-' }}</p>
                    </div>
                    @if($custodyLog->checkin_date)
                    <div>
                        <h2 class="text-xs font-medium text-gray-500 uppercase tracking-wider">{{ __('Data de Devolução') }}</h2>
                        <p class="text-gray-900">{{ $custodyLog->checkin_date->format('d/m/Y') }}</p>
                    </div>
                    @endif
                </div>
            </div>

            {{-- Militar Responsável --}}
            <div class="p-6 border-b border-gray-200">
                <h2 class="text-lg font-medium text-gray-900 mb-3">{{ __('Militar Responsável') }}</h2>
                @if($custodyLog->user)
                    <div class="flex items-center">
                        <div class="flex-shrink-0 h-12 w-12 bg-blue-100 rounded-full flex items-center justify-center">
                            <span class="text-fab-blue font-semibold text-lg">{{ substr($custodyLog->user->name, 0, 1) }}</span>
                        </div>
                        <div class="ml-4">
                            <p class="text-gray-900 font-medium">{{ $custodyLog->user->rank }} {{ $custodyLog->user->name }}</p>
                            <p class="text-sm text-gray-500">ID: {{ $custodyLog->user->military_id ?? 'N/A' }} | {{ $custodyLog->user->email ?? 'Sem email' }}</p>
                        </div>
                    </div>
                @else
                    <p class="text-gray-500">{{ __('Usuário não encontrado.') }}</p>
                @endif
            </div>

            {{-- Lista de Ativos --}}
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900 mb-4">
                    {{ $custodyLog->checkin_date ? __('Itens da cautela') : __('Itens com o militar') }} ({{ $custodyLog->listedAssets()->count() }})
                </h2>
                <div class="md:border md:border-gray-200 rounded-md">
                    <x-ui.table>
                        <x-slot name="head">
                            <x-ui.th>#</x-ui.th>
                            <x-ui.th>{{ __('QR Code') }}</x-ui.th>
                            <x-ui.th>{{ __('Nome') }}</x-ui.th>
                            <x-ui.th>{{ __('Nº Série') }}</x-ui.th>
                            <x-ui.th>{{ __('BMP (patrimônio)') }}</x-ui.th>
                        </x-slot>

                        @forelse($custodyLog->listedAssets() as $index => $asset)
                            <tr wire:key="asset-{{ $asset->id }}">
                                <x-ui.td label="#">{{ str_pad($index + 1, 2, '0', STR_PAD_LEFT) }}</x-ui.td>
                                <x-ui.td label="QR Code"><span class="font-mono text-gray-900">{{ $asset->qr_code }}</span></x-ui.td>
                                <x-ui.td label="Nome"><span class="text-gray-900">{{ $asset->name }}</span> <x-ui.demo-badge :record="$asset" />@include('livewire.custody.partials.item-history')</x-ui.td>
                                <x-ui.td label="Nº Série"><span class="font-mono">{{ $asset->serial_number ?? '-' }}</span></x-ui.td>
                                <x-ui.td label="BMP (patrimônio)">{{ $asset->patrimony_number ?? '-' }}</x-ui.td>
                            </tr>
                        @empty
                            <x-ui.empty-row :colspan="5" message="Nenhum ativo nesta cautela." />
                        @endforelse
                    </x-ui.table>
                </div>
                @include('livewire.custody.partials.returned-items', ['returned' => $custodyLog->returnedAssets()])
            </div>

            {{-- Observações --}}
            @if($custodyLog->notes)
            <div class="p-6 border-t border-gray-200">
                <h2 class="text-lg font-medium text-gray-900 mb-2">{{ __('Observações') }}</h2>
                <div class="bg-gray-50 p-4 rounded-md text-gray-700 whitespace-pre-wrap">{{ $custodyLog->notes }}</div>
            </div>
            @endif

            {{-- Ações --}}
            @if(!$custodyLog->checkin_date)
            <div class="p-6 bg-gray-50 flex flex-wrap justify-end gap-3">
                @can('update', $custodyLog)
                <x-secondary-button :href="route('custody.edit', $custodyLog)">{{ __('Devolver ou incluir item') }}</x-secondary-button>
                <x-primary-button type="button" wire:click="openCheckinModal">
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    {{ __('Dar Baixa na Cautela') }}
                </x-primary-button>
                @endcan
            </div>
            @endif
        </div>

        @include('livewire.custody.partials.returns')

        {{-- Documento Assinado --}}
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900 mb-4 flex items-center">
                    <svg class="w-5 h-5 mr-2 text-fab-blue" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    </svg>
                    {{ __('Documento Assinado') }}
                </h2>

                @if($termOutdated)
                    <x-ui.alert type="warning" class="mb-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="font-medium">{{ __('O termo assinado está desatualizado.') }}</p>
                                <p>{{ __('Os itens com o militar mudaram depois dele. Imprima o termo novo, colha a assinatura e envie. O anterior fica no histórico.') }}</p>
                            </div>
                            <x-secondary-button :href="route('custody.print', $custodyLog)" target="_blank" class="shrink-0 justify-center">{{ __('Imprimir termo novo') }}</x-secondary-button>
                        </div>
                    </x-ui.alert>
                @endif

                @if($custodyLog->signed_term_url)
                    {{-- Documento disponível --}}
                    <x-ui.alert type="success">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <svg class="w-10 h-10 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                </div>
                                <div class="ml-4">
                                    <h3 class="text-sm font-medium text-green-800">{{ __('Documento Assinado Disponível') }}</h3>
                                    <p class="text-sm text-green-600">{{ __('A cautela possui o termo de responsabilidade assinado.') }}</p>
                                    <p class="text-xs text-gray-500 mt-1 break-all">
                                        <span class="font-medium">{{ __('Arquivo:') }}</span> {{ basename($custodyLog->signed_term_url) }}
                                    </p>
                                    @if($term)
                                        @include('livewire.custody.partials.document-hash', ['document' => $term])
                                    @endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2 sm:justify-end">
                                <x-primary-button :href="route('custody.signed-document', $custodyLog)" target="_blank">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    {{ __('Visualizar') }}
                                </x-primary-button>
                                <x-secondary-button wire:click="downloadSignedDocument">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                                    </svg>
                                    {{ __('Download') }}
                                </x-secondary-button>
                                @can('update', $custodyLog)
                                <x-secondary-button wire:click="openUploadModal">{{ __('Enviar termo novo') }}</x-secondary-button>
                                <x-danger-button type="button" wire:click="openRemoveModal">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                    </svg>
                                    {{ __('Remover') }}
                                </x-danger-button>
                                @endcan
                            </div>
                        </div>
                    </x-ui.alert>
                @else
                    {{-- Documento pendente --}}
                    <x-ui.alert type="warning">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                            <div class="flex items-center">
                                <div class="flex-shrink-0">
                                    <svg class="w-10 h-10 text-yellow-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                    </svg>
                                </div>
                                <div class="ml-4">
                                    <h3 class="text-sm font-medium text-yellow-800">{{ __('Documento Assinado Pendente') }}</h3>
                                    <p class="text-sm text-yellow-600">{{ __('O termo de responsabilidade assinado ainda não foi enviado.') }}</p>
                                </div>
                            </div>
                            @can('update', $custodyLog)
                            <x-primary-button type="button" wire:click="openUploadModal">
                                <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12" />
                                </svg>
                                {{ __('Enviar Documento') }}
                            </x-primary-button>
                            @endcan
                        </div>
                    </x-ui.alert>
                @endif

                @if($pastTerms->isNotEmpty())
                    <h3 class="mt-6 mb-2 text-sm font-medium text-gray-900">{{ __('Termos anteriores') }}</h3>
                    <ul class="divide-y divide-gray-100 text-sm text-gray-600">
                        @foreach($pastTerms as $old)
                            <li wire:key="document-{{ $old->id }}" class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="min-w-0">
                                    <p>Enviado {{ $old->uploaded_at ? 'em '.$old->uploaded_at->format('d/m/Y H:i') : 'em data não registrada' }}{{ $old->uploader ? ' por '.$old->uploader->name : '' }}{{ $old->justification ? ': '.$old->justification : '' }}</p>
                                    @if($old->removed_at)
                                        <p>Removido em {{ $old->removed_at->format('d/m/Y H:i') }}{{ $old->remover ? ' por '.$old->remover->name : '' }}: {{ $old->removal_reason }}</p>
                                    @else
                                        <p>{{ __('Substituído por um termo mais novo.') }}</p>
                                    @endif
                                    @include('livewire.custody.partials.document-hash', ['document' => $old])
                                </div>
                                @can($old->removed_at ? 'update' : 'view', $custodyLog)
                                    <x-secondary-button wire:click="downloadDocument({{ $old->id }})">{{ __('Baixar') }}</x-secondary-button>
                                @endcan
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>

{{-- Envio do documento --}}
<x-modal name="upload-modal" :title="$uploadReturnId ? __('Enviar Comprovante de Devolução Assinado') : __('Enviar Documento Assinado')" :show="$showUploadModal" maxWidth="lg">
    <form wire:submit="uploadSignedDocument" class="p-6">
        <div class="mb-4">
            <x-input-label for="signedDocument" :value="__('Arquivo').' (PDF, JPG, PNG - máx. 10MB)'" class="mb-2" />
            <input type="file" id="signedDocument" wire:model="signedDocument" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-sm text-gray-500 file:mr-4 file:min-h-11 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-blue-50 file:text-fab-blue hover:file:bg-blue-100">
            <p wire:loading wire:target="signedDocument" class="mt-2 text-sm text-gray-500">{{ __('Enviando o arquivo...') }}</p>
            <x-input-error :messages="$errors->get('signedDocument')" class="mt-2" />
        </div>

        <div class="mb-4">
            <x-input-label for="uploadJustification" :value="__('Justificativa')" class="mb-2" />
            <x-textarea id="uploadJustification" wire:model="uploadJustification" class="w-full" placeholder="Ex: Documento assinado pelo responsável em 04/02/2026" />
            <x-input-error :messages="$errors->get('uploadJustification')" class="mt-2" />
        </div>

        <div class="flex flex-wrap justify-end gap-3">
            <x-secondary-button x-on:click="$dispatch('close')">{{ __('Cancelar') }}</x-secondary-button>
            <x-primary-button>{{ __('Enviar') }}</x-primary-button>
        </div>
    </form>
</x-modal>

<x-confirm-modal id="remove-document-modal" title="Remover Documento Assinado" message="A cautela volta a ficar sem termo assinado. O arquivo não é apagado: continua em Termos anteriores, com o motivo da remoção.">
    <x-slot name="body">
        <x-input-label for="removeJustification" :value="__('Justificativa para remoção')" class="mb-2" />
        <x-textarea id="removeJustification" wire:model="removeJustification" class="w-full" placeholder="Ex: Documento enviado incorretamente, necessário reenviar" />
        <x-input-error :messages="$errors->get('removeJustification')" class="mt-2" />
    </x-slot>
    <x-danger-button type="button" wire:click="removeSignedDocument" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Remover') }}</x-danger-button>
</x-confirm-modal>

<x-confirm-modal id="checkin-modal" title="Dar Baixa na Cautela" message="Ao dar baixa, todos os itens que ainda estão com o militar serão devolvidos e ficarão disponíveis. Para receber só um deles, use Devolver ou incluir item." confirmColor="green">
    <x-slot name="body">
        <x-input-label for="checkinJustification" :value="__('Motivo da baixa')" class="mb-2" />
        <x-textarea id="checkinJustification" wire:model="checkinJustification" class="w-full" placeholder="Ex: Devolução programada, transferência de setor, fim de uso..." />
        <x-input-error :messages="$errors->get('checkinJustification')" class="mt-2" />
        <x-input-error :messages="$errors->get('custody')" class="mt-2" />
    </x-slot>
    <x-primary-button type="button" wire:click="performCheckin" class="w-full justify-center sm:ml-3 sm:w-auto">{{ __('Confirmar Baixa') }}</x-primary-button>
</x-confirm-modal>
</div>
