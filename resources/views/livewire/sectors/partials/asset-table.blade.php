<x-ui.table>
    <x-slot name="head">
        <x-ui.th>{{ __('Ativo') }}</x-ui.th>
        <x-ui.th>{{ __('QR Code') }}</x-ui.th>
        <x-ui.th align="right">{{ __('Ações') }}</x-ui.th>
    </x-slot>

    @foreach($assets as $asset)
        <tr wire:key="{{ ($isCustody ?? false) ? 'cautela' : 'setor' }}-{{ $asset->id }}">
            <x-ui.td label="Ativo">
                <div class="text-xs font-semibold text-gray-800">{{ $asset->name }}</div> <x-ui.demo-badge :record="$asset" />
                <div class="text-xs text-gray-400">{{ $asset->brand }} / {{ $asset->model }}</div>
            </x-ui.td>
            <x-ui.td label="QR Code">
                <span class="text-xs font-mono {{ ($isCustody ?? false) ? 'text-orange-600' : 'text-fab-blue' }}">{{ $asset->qr_code }}</span>
            </x-ui.td>
            <x-ui.td actions>
                <x-ui.icon-button label="Ver Detalhes do Ativo" :href="route('assets.edit', $asset)" wire:navigate>
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                    </svg>
                </x-ui.icon-button>
            </x-ui.td>
        </tr>
    @endforeach
</x-ui.table>
