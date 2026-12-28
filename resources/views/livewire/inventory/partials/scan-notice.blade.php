{{-- Resultado da última leitura. Fica na tela e no leitor, um visível por vez. --}}
@if($scanNotice)
    <div wire:key="aviso-{{ $place }}-{{ $scanNotice['number'] }}">
        <x-ui.alert :type="$scanNotice['type']" class="break-words font-semibold" data-leitura="{{ $scanNotice['type'] }}" :data-aviso="$scanNotice['type']" aria-live="off">{{ $scanNotice['text'] }}</x-ui.alert>
    </div>
@endif
