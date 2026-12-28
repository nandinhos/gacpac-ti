{{-- O que aconteceu com o item depois da emissão --}}
@if($asset->pivot->added_by)
    <div class="mt-1 text-xs text-gray-500">Incluído em {{ $asset->pivot->created_at->format('d/m/Y H:i') }} por {{ $authors[$asset->pivot->added_by] ?? 'usuário não encontrado' }}: {{ $asset->pivot->add_reason }}</div>
@endif
@if($asset->pivot->returned_at)
    <div class="mt-1"><x-ui.badge>Devolvido em {{ \Illuminate\Support\Carbon::parse($asset->pivot->returned_at)->format('d/m/Y H:i') }}</x-ui.badge></div>
    <div class="mt-1 text-xs text-gray-500">{{ collect([$authors[$asset->pivot->returned_by] ?? null, $asset->pivot->return_reason])->filter()->implode(': ') }}</div>
    @if($asset->pivot->custody_return_id)
        <a href="{{ route('custody.return-print', $asset->pivot->custody_return_id) }}" target="_blank" class="mt-1 inline-flex items-center max-md:min-h-11 text-xs font-medium text-fab-blue hover:text-fab-blue-hover">{{ __('Imprimir comprovante') }}</a>
    @else
        <div class="mt-1 text-xs text-gray-500">{{ __('Sem selo: devolução anterior a ele.') }}</div>
    @endif
@endif
