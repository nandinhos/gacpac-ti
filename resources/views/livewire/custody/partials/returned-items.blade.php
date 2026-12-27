{{-- O que já saiu da cautela aberta: fica só como histórico --}}
@if($returned->isNotEmpty())
    <h3 class="mt-8 mb-4 text-lg font-medium text-gray-900">{{ __('Itens já devolvidos') }} ({{ $returned->count() }})</h3>
    <x-ui.table>
        <x-slot name="head">
            <x-ui.th>{{ __('Nome') }}</x-ui.th>
            <x-ui.th>{{ __('QR Code') }}</x-ui.th>
            <x-ui.th>{{ __('BMP (patrimônio)') }}</x-ui.th>
        </x-slot>

        @foreach($returned as $asset)
            <tr wire:key="returned-{{ $asset->id }}">
                <x-ui.td label="Nome"><span class="text-gray-900">{{ $asset->name }}</span> <x-ui.demo-badge :record="$asset" />@include('livewire.custody.partials.item-history')</x-ui.td>
                <x-ui.td label="QR Code"><span class="font-mono">{{ $asset->qr_code }}</span></x-ui.td>
                <x-ui.td label="BMP (patrimônio)">{{ $asset->patrimony_number ?? '-' }}</x-ui.td>
            </tr>
        @endforeach
    </x-ui.table>
@endif
