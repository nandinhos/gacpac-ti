{{-- Cada devolução com o selo e o comprovante assinado em papel --}}
@if($returns->isNotEmpty())
<div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
    <div class="p-6">
        <h2 class="text-lg font-medium text-gray-900 mb-4">{{ __('Devoluções') }} ({{ $returns->count() }})</h2>
        <div class="space-y-4">
            @foreach($returns as $return)
                @php($sealed = $return->data())
                @php($receipt = $return->documents->first())
                @php($status = $return->status())
                <div wire:key="return-{{ $return->id }}" class="rounded-md border border-gray-200 p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="text-sm font-medium text-gray-900">{{ $return->returnedAt()->format('d/m/Y H:i') }}: {{ collect($sealed['itens'])->pluck('nome')->join(', ') }}</p>
                        <x-ui.badge :color="$status->color()" class="!whitespace-normal">{{ $status->label() }}</x-ui.badge>
                    </div>
                    <p class="mt-1 text-sm text-gray-600">{{ collect([$sealed['recebido_por'] ? 'Recebido por '.$sealed['recebido_por'] : null, $sealed['motivo']])->filter()->implode(': ') }}</p>
                    <p class="mt-2 text-xs text-gray-500">{{ __('Selo HMAC-SHA256') }}</p>
                    <p class="font-mono text-xs text-gray-700 break-words">{{ $return->readableSeal() }}</p>
                    @if($receipt)
                        <p class="mt-3 text-sm text-green-700">Comprovante assinado enviado em {{ $receipt->uploaded_at->format('d/m/Y H:i') }}{{ $receipt->uploader ? ' por '.$receipt->uploader->name : '' }}.</p>
                        @include('livewire.custody.partials.document-hash', ['document' => $receipt])
                    @else
                        <p class="mt-3 text-sm text-yellow-700">{{ __('Comprovante assinado ainda não enviado.') }}</p>
                    @endif
                    <div class="mt-3 flex flex-wrap gap-2">
                        <x-secondary-button :href="route('custody.return-print', $return)" target="_blank">{{ __('Imprimir comprovante') }}</x-secondary-button>
                        @if($receipt)
                            <x-secondary-button wire:click="downloadDocument({{ $receipt->id }})">{{ __('Baixar assinado') }}</x-secondary-button>
                        @endif
                        @can('update', $custodyLog)
                            <x-secondary-button wire:click="openUploadModal({{ $return->id }})">{{ $receipt ? __('Trocar assinado') : __('Enviar assinado') }}</x-secondary-button>
                        @endcan
                    </div>
                    @if($return->documents->count() > 1)
                        <div class="mt-3 text-xs text-gray-500">
                            {{ __('Enviados antes:') }}
                            @foreach($return->documents->skip(1) as $old)
                                <x-secondary-button wire:key="old-receipt-{{ $old->id }}" wire:click="downloadDocument({{ $old->id }})" class="ml-1 !px-2 !py-1">{{ $old->uploaded_at->format('d/m/Y H:i') }}</x-secondary-button>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
</div>
@endif
