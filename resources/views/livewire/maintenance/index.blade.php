<div>
    @if(!$isEmbedded)
        <x-ui.page-header :title="__('Manutenções')" :subtitle="'Ativo: '.$asset->name.' ('.$asset->qr_code.')'">
            <x-slot name="actions">
                <x-secondary-button href="javascript:history.back()">{{ __('Voltar') }}</x-secondary-button>
                @if($canConclude)
                    <x-secondary-button type="button" x-on:click="$dispatch('open-confirm-conclude-maintenance')">{{ __('Concluir manutenção') }}</x-secondary-button>
                @endif
                @can('create', \App\Models\MaintenanceRecord::class)
                    <x-primary-button :href="route('maintenance.create', $asset)">{{ __('Nova Manutenção') }}</x-primary-button>
                @endcan
            </x-slot>
        </x-ui.page-header>

        @if(session()->has('message'))
            <x-ui.alert type="success" class="mb-4">{{ session('message') }}</x-ui.alert>
        @endif
    @else
        <div class="mb-6 flex flex-wrap justify-end gap-2">
            @if($canConclude)
                <x-secondary-button type="button" x-on:click="$dispatch('open-confirm-conclude-maintenance')">{{ __('Concluir manutenção') }}</x-secondary-button>
            @endif
            @can('create', \App\Models\MaintenanceRecord::class)
                <x-primary-button :href="route('maintenance.create', $asset)">{{ __('Nova Manutenção') }}</x-primary-button>
            @endcan
        </div>
    @endif

    @if(session()->has('concluded'))
        <x-ui.alert type="success" class="mb-4">{{ session('concluded') }}</x-ui.alert>
    @endif
    @if($previousCustodyId && $asset->status === \App\Enums\AssetStatus::DISPONIVEL)
        @can('create', \App\Models\CustodyLog::class)
            <x-ui.alert type="info" class="mb-4">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <p>O ativo foi devolvido pelo militar para esta manutenção. Se volta para ele, emita uma cautela nova: ela já vem preenchida com o que foi devolvido.</p>
                    <x-primary-button :href="route('custody.create', ['anterior' => $previousCustodyId, 'ativo' => $asset->id])" class="shrink-0 justify-center">{{ __('Emitir cautela nova') }}</x-primary-button>
                </div>
            </x-ui.alert>
        @endcan
    @endif
    <x-input-error :messages="$errors->get('asset')" class="mb-4" />
    <x-input-error :messages="$errors->get('record')" class="mb-4" />

    <!-- Resumo -->
    <div class="mb-6 grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg border-l-4 border-blue-500">
            <div class="p-4">
                <p class="text-sm font-medium text-gray-600 uppercase">{{ __('Total de Registros') }}</p>
                <p class="text-2xl font-semibold text-gray-900">{{ $records->total() }}</p>
            </div>
        </div>

        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg border-l-4 border-green-500">
            <div class="p-4">
                <p class="text-sm font-medium text-gray-600 uppercase">{{ __('Custo Total') }}</p>
                <p class="text-2xl font-semibold text-gray-900">R$ {{ number_format($totalCost, 2, ',', '.') }}</p>
            </div>
        </div>

        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg border-l-4 border-yellow-500">
            <div class="p-4">
                <p class="text-sm font-medium text-gray-600 uppercase">{{ __('Próxima Manutenção') }}</p>
                @php
                    $next = $records->whereNull('annulled_at')->where('next_maintenance_date', '!=', null)
                        ->sortBy('next_maintenance_date')
                        ->first();
                @endphp
                <p class="text-2xl font-semibold text-gray-900">
                    {{ $next?->next_maintenance_date?->format('d/m/Y') ?? 'N/A' }}
                </p>
            </div>
        </div>
    </div>

    <!-- Filtros -->
    <div class="mb-6 flex flex-wrap gap-4">
        <x-text-input wire:model.live.debounce.300ms="search" type="text" class="w-full md:w-auto md:flex-1" placeholder="Buscar por descrição, responsável..." />
        <x-select wire:model.live="typeFilter" aria-label="Filtrar por tipo" class="w-full md:w-48">
            <option value="">Todos os tipos</option>
            @foreach(\App\Enums\MaintenanceType::cases() as $option)
                <option value="{{ $option->value }}">{{ $option->label() }}</option>
            @endforeach
        </x-select>
    </div>

    <!-- Tabela -->
    <x-ui.card>
        <x-ui.table>
            <x-slot name="head">
                <x-ui.th>Data</x-ui.th>
                <x-ui.th>Tipo</x-ui.th>
                <x-ui.th>Serviço / Upgrade</x-ui.th>
                <x-ui.th>Técnico / Notas</x-ui.th>
                <x-ui.th>Próxima</x-ui.th>
                <x-ui.th align="right">Custo</x-ui.th>
                <x-ui.th align="right">Ações</x-ui.th>
            </x-slot>

            @forelse ($records as $record)
                <tr wire:key="record-{{ $record->id }}">
                    <x-ui.td label="Data" class="whitespace-nowrap">{{ $record->date->format('d/m/Y') }}</x-ui.td>
                    <x-ui.td label="Tipo">
                        <x-ui.badge :color="$record->type === 'preventiva' ? 'blue' : 'orange'">{{ ucfirst($record->type) }}</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td label="Serviço / Upgrade" class="md:max-w-xs">
                        <div class="md:truncate">{{ $record->description }}</div> <x-ui.demo-badge :record="$record" />
                        @if($record->is_upgrade)
                            <div class="mt-1 flex flex-wrap items-center gap-1">
                                <x-ui.badge color="purple">Upgrade</x-ui.badge>
                                @if($record->annulled_at)
                                    <x-ui.badge color="red">Anulado</x-ui.badge>
                                @else
                                    <x-ui.badge color="green">Válido</x-ui.badge>
                                @endif
                                @if(! $upgradeLines->has($record->id))
                                    <x-ui.badge color="gray">registro antigo</x-ui.badge>
                                @endif
                            </div>
                            @foreach($upgradeLines->get($record->id, []) as ['change' => $change, 'before' => $before])
                                <p class="text-xs mt-1 break-words" data-upgrade="{{ $change->component->value }}">
                                    <span class="font-medium text-gray-700">{{ $change->component->label() }}:</span>
                                    {{ $before ?? 'não informado' }} → {{ $change->value }}
                                    @if($change->annulled_at && ! $record->annulled_at)
                                        (linha anulada)
                                    @endif
                                </p>
                            @endforeach
                            @if($record->annulled_at)
                                <p class="text-xs mt-1 break-words">Anulado em {{ $record->annulled_at->format('d/m/Y') }} por {{ $record->annuller->name }}: {{ $record->annulment_reason }}</p>
                            @endif
                        @endif
                        @if($record->parts_replaced)
                            <p class="text-xs mt-1 italic">Peças: {{ Str::limit($record->parts_replaced, 50) }}</p>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Técnico / Notas">
                        <div>{{ $record->performed_by }}</div>
                        @if($record->notes)
                            <div class="text-xs text-gray-400 md:truncate md:max-w-[150px]" title="{{ $record->notes }}">{{ $record->notes }}</div>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Próxima" class="whitespace-nowrap">
                        @if($record->next_maintenance_date)
                            @if($record->next_maintenance_date->isPast())
                                <span class="text-red-600 font-medium">{{ $record->next_maintenance_date->format('d/m/Y') }}</span>
                            @elseif($record->next_maintenance_date->diffInDays(now()) <= 30)
                                <span class="text-yellow-600 font-medium">{{ $record->next_maintenance_date->format('d/m/Y') }}</span>
                            @else
                                <span class="text-gray-600">{{ $record->next_maintenance_date->format('d/m/Y') }}</span>
                            @endif
                        @else
                            <span class="text-gray-400">-</span>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Custo" class="whitespace-nowrap md:text-right">
                        @if($record->annulled_at)
                            <del>R$ {{ number_format($record->cost ?? 0, 2, ',', '.') }}</del>
                            <div class="text-xs">fora do total</div>
                        @else
                            R$ {{ number_format($record->cost ?? 0, 2, ',', '.') }}
                        @endif
                    </x-ui.td>
                    <x-ui.td actions>
                        @if($record->is_upgrade)
                            @if(! $record->annulled_at)
                                @can('annul', $record)
                                    <x-secondary-button type="button" wire:click="confirmAnnul({{ $record->id }})">{{ __('Anular') }}</x-secondary-button>
                                @endcan
                            @endif
                        @elsecan('delete', $record)
                            <x-ui.icon-button label="Excluir" danger wire:click="confirmDelete({{ $record->id }})">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </x-ui.icon-button>
                        @endif
                    </x-ui.td>
                </tr>
                @if($record->photos->isNotEmpty())
                    <tr wire:key="fotos-{{ $record->id }}" data-fotos="{{ $record->id }}">
                        <x-ui.td colspan="7">
                            <div class="grid grid-cols-2 gap-4">
                                @foreach([\App\Enums\PhotoMoment::ANTES, \App\Enums\PhotoMoment::DEPOIS] as $moment)
                                    <div data-momento="{{ $moment->value }}">
                                        <p class="mb-2 text-xs font-semibold text-fab-blue">{{ $moment->label() }}</p>
                                        <div class="flex flex-wrap gap-3">
                                            @forelse($record->photos->where('moment', $moment)->sortBy('id') as $photo)
                                                <x-ui.evidence-photo wire:key="evidencia-{{ $photo->id }}" :photo="$photo" :index="$evidence->search(fn ($item) => $item->is($photo))" />
                                            @empty
                                                <p class="text-xs text-gray-500">Sem foto.</p>
                                            @endforelse
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </x-ui.td>
                    </tr>
                @endif
            @empty
                <x-ui.empty-row :colspan="7" message="Nenhum registro de manutenção encontrado." />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $records->links() }}
        </div>
    </x-ui.card>

    @if($evidence->isNotEmpty())
        {{-- A chave muda com o conjunto: o Alpine guarda a lista ao iniciar --}}
        <div wire:key="ampliada-{{ md5($evidence->pluck('id')->implode(',').$evidence->pluck('annulled_at')->implode(',')) }}">
            <x-photo-lightbox :photos="$evidence" />
        </div>
    @endif

    @if($canConclude)
        <x-confirm-modal
            id="conclude-maintenance"
            title="Concluir manutenção"
            message="O ativo voltará ao status Disponível. Confirma a conclusão?"
            confirmColor="green"
        >
            <x-primary-button type="button" wire:click="conclude" class="w-full justify-center sm:ml-3 sm:w-auto">
                Sim, concluir
            </x-primary-button>
        </x-confirm-modal>
    @endif

    <x-confirm-modal
        id="delete-maintenance"
        title="Excluir Manutenção"
        message="Tem certeza que deseja excluir este registro de manutenção? Esta ação não pode ser desfeita."
        cancelText="Cancelar"
    >
        <x-danger-button type="button" wire:click="delete({{ (int) $confirmingDelete }})" class="w-full justify-center sm:ml-3 sm:w-auto">
            Sim, excluir
        </x-danger-button>
    </x-confirm-modal>

    <x-confirm-modal
        id="annul-upgrade"
        title="Anular upgrade"
        message="O upgrade continua no histórico, marcado como anulado. As linhas de configuração dele são anuladas, a configuração atual é recalculada e o custo sai dos totais."
    >
        <x-slot name="body">
            <x-input-label for="upgrade_annulment_reason" :value="__('Motivo da anulação')" />
            <x-textarea wire:model="reason" id="upgrade_annulment_reason" class="block mt-1 w-full" />
            <x-input-error :messages="$errors->get('reason')" class="mt-2" />
        </x-slot>
        <x-danger-button type="button" wire:click="annul" class="w-full justify-center sm:ml-3 sm:w-auto">
            {{ __('Anular upgrade') }}
        </x-danger-button>
    </x-confirm-modal>
</div>
