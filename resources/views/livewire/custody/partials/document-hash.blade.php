{{-- Impressão digital do arquivo enviado --}}
@if($document->sha256)
    <p class="mt-1 text-xs text-gray-500 break-all">SHA-256: <span class="font-mono">{{ $document->sha256 }}</span></p>
    @unless($document->isIntact())
        <p class="mt-1 text-xs font-medium text-red-700">{{ __('Atenção: o arquivo guardado não é mais o que foi enviado, ou não foi encontrado.') }}</p>
    @endunless
@endif
