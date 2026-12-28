<div>
    <x-ui.page-header :title="__('Logs de Auditoria')" />

    <x-ui.card>
        <div class="mb-6">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
                <div class="lg:col-span-1">
                    <x-text-input wire:model.live.debounce.500ms="search" type="text" class="block w-full" placeholder="Buscar Conteúdo..." />
                </div>
                <div>
                    <x-select wire:model.live="user_id" aria-label="Filtrar por usuário" class="block w-full">
                        <option value="">Todos os Usuários</option>
                        @foreach($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div>
                    <x-select wire:model.live="model_type" aria-label="Filtrar por objeto" class="block w-full">
                        <option value="">Todos os Objetos</option>
                        @foreach($models as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div>
                    <x-select wire:model.live="event" aria-label="Filtrar por ação" class="block w-full">
                        <option value="">Todas as Ações</option>
                        @foreach($events as $evt)
                            <option value="{{ $evt }}">{{ $eventLabels[$evt][0] }}</option>
                        @endforeach
                    </x-select>
                </div>
                <div>
                     <div class="flex gap-2">
                        <x-text-input wire:model.live="date_from" aria-label="Data inicial" type="date" class="block w-full min-w-0" placeholder="De" />
                        <x-text-input wire:model.live="date_to" aria-label="Data final" type="date" class="block w-full min-w-0" placeholder="Até" />
                     </div>
                </div>
            </div>
        </div>

        <x-ui.table>
            <x-slot name="head">
                <x-ui.th sort="created_at">Data</x-ui.th>
                <x-ui.th sort="user_id">Usuário</x-ui.th>
                <x-ui.th>Objeto</x-ui.th>
                <x-ui.th sort="event">Ação</x-ui.th>
                <x-ui.th>Alterações</x-ui.th>
            </x-slot>

            @forelse ($logs as $log)
                <tr wire:key="audit-{{ $log->id }}">
                    <x-ui.td label="Data">
                        {{ $log->created_at->format('d/m/Y H:i:s') }}
                    </x-ui.td>
                    <x-ui.td label="Usuário">
                        {{ $log->user->name ?? 'Sistema/Anônimo' }}
                    </x-ui.td>
                    <x-ui.td label="Objeto">
                        {{ $log->objectLabel() }} <span class="text-xs text-gray-400">#{{ $log->auditable_id }}</span>
                    </x-ui.td>
                    <x-ui.td label="Ação">
                        <x-ui.badge :color="$eventLabels[$log->event][1] ?? 'gray'">{{ $eventLabels[$log->event][0] ?? $log->event }}</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td label="Alterações">
                        @if($log->event === 'updated')
                            <details class="group">
                                <summary class="cursor-pointer text-fab-blue hover:text-fab-blue-hover text-[11px] font-medium focus:outline-none flex items-center gap-1">
                                    <svg class="w-3 h-3 transition-transform group-open:rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                    Ver Diferenças
                                </summary>
                                <div class="mt-1 bg-[#1e1e1e] p-2 rounded border border-gray-700 shadow-inner font-mono text-[10px] leading-relaxed">
                                    @foreach(collect($log->new_values)->except('updated_at') as $key => $new)
                                        <div class="grid grid-cols-[auto,1fr] gap-x-3 border-b border-gray-800/50 pb-1 mb-1 last:border-0 last:pb-0 last:mb-0">
                                            <span class="text-[#c678dd] font-semibold whitespace-nowrap">{{ $key }}:</span>
                                            <div class="break-all">
                                                @if(array_key_exists($key, $log->old_values ?? []))
                                                    <span class="text-[#e06c75] line-through decoration-white/20 mr-2">{{ \App\Models\AuditLog::display($log->old_values[$key]) }}</span>
                                                @endif
                                                <span class="text-[#98c379]">{{ \App\Models\AuditLog::display($new) }}</span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @elseif($log->new_values || $log->old_values)
                            <details class="group">
                                <summary class="cursor-pointer text-fab-blue hover:text-fab-blue-hover text-[11px] font-medium focus:outline-none flex items-center gap-1">
                                    <svg class="w-3 h-3 transition-transform group-open:rotate-90" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                    Ver Dados
                                </summary>
                                <div class="mt-1 bg-[#1e1e1e] p-2 rounded border border-gray-700 shadow-inner font-mono text-[10px] leading-relaxed text-[#abb2bf] break-all">
                                    @foreach($log->new_values ?? $log->old_values ?? [] as $key => $value)
                                        <div class="grid grid-cols-[auto,1fr] gap-x-3">
                                            <span class="text-[#c678dd] font-semibold whitespace-nowrap">{{ $key }}:</span>
                                            <span class="text-[#98c379]">{{ \App\Models\AuditLog::display($value) }}</span>
                                        </div>
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="5" message="Nenhum registro de auditoria encontrado" />
            @endforelse
        </x-ui.table>

        <div class="mt-4">
            {{ $logs->links() }}
        </div>
    </x-ui.card>
</div>
