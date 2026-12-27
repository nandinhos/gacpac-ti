{{-- Miniatura de uma foto de evidência; o clique a amplia no x-photo-lightbox, pela posição --}}
@props(['photo', 'index'])

<figure class="w-32 text-left" data-evidencia="{{ $photo->id }}">
    <button type="button" class="block rounded-md focus:outline-none focus:ring-2 focus:ring-fab-blue" aria-label="Ampliar foto"
        onclick="window.dispatchEvent(new CustomEvent('open-lightbox', { detail: { index: {{ $index }} } }))">
        <img src="{{ $photo->storage_url }}" alt="Foto: {{ $photo->moment->label() }}" loading="lazy"
            @class(['h-24 w-32 rounded-md border border-gray-200 object-cover', 'opacity-50 grayscale' => $photo->annulled_at]) />
    </button>
    <figcaption class="mt-1 text-xs text-gray-500 break-words">
        {{ $photo->uploaded_at->format('d/m/Y H:i') }}<br>{{ $photo->author?->name ?? 'autor não informado' }}
        @if($photo->annulled_at)
            <br><x-ui.badge color="red">Anulada</x-ui.badge> {{ $photo->annulment_reason }}
        @endif
    </figcaption>
</figure>
