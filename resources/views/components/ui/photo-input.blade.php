{{-- Seleção de fotos num componente Livewire, com prévia e erros do campo --}}
@props(['model', 'label', 'files' => null, 'hint' => null, 'multiple' => true])

@php($id = 'fotos_'.$model)

<div {{ $attributes }}>
    <x-input-label :for="$id" :value="$label" />
    {{-- Dois campos no mesmo modelo: "capture" abre a câmera; sem ele, o aparelho abre a galeria --}}
    <div class="mt-1 flex flex-wrap gap-2">
        <x-ui.file-button :id="$id.'_camera'" wire:model="{{ $model }}" :multiple="$multiple" accept="image/*" capture="environment">Tirar foto</x-ui.file-button>
        <x-ui.file-button :id="$id" wire:model="{{ $model }}" :multiple="$multiple" accept="image/jpeg,image/png,image/webp">Escolher da galeria</x-ui.file-button>
    </div>
    <p class="mt-1 text-xs text-gray-500">{{ $hint ? $hint.' ' : '' }}JPG, PNG ou WEBP, até 10 MB por foto.</p>
    <p wire:loading wire:target="{{ $model }}" class="mt-1 text-xs text-fab-blue">Enviando...</p>
    <x-input-error :messages="$errors->get($model)" class="mt-2" />
    <x-input-error :messages="collect($errors->get($model.'.*'))->flatten()->all()" class="mt-2" />

    @if($files)
        <div class="mt-2 flex flex-wrap gap-2" data-previa="{{ $model }}">
            @foreach(\Illuminate\Support\Arr::wrap($files) as $file)
                @if($file->isPreviewable())
                    <img src="{{ $file->temporaryUrl() }}" alt="Prévia da foto selecionada" class="h-20 w-20 rounded-md border border-gray-200 object-cover" />
                @endif
            @endforeach
        </div>
    @endif
</div>
