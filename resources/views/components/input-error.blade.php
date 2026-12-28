@props(['messages'])

@if ($messages)
    @php
        // Acha o campo dono destas mensagens em todos os sacos de erros (ex.: updatePassword);
        // o acessibilidade.js liga a lista a ele
        $campos = collect(isset($errors) ? $errors->getBags() : [])
            ->flatMap(fn ($saco) => collect($saco->getMessages())->map(fn ($doCampo, $campo) => compact('campo', 'doCampo'))->values())
            ->filter(fn ($erro) => array_intersect($erro['doCampo'], \Illuminate\Support\Arr::flatten((array) $messages)))
            ->map(fn ($erro) => preg_replace('/\.(\d+|\*)$/', '', $erro['campo']))
            ->unique()
            ->implode(' ');
    @endphp
    <ul {{ $attributes->merge(['class' => 'text-sm text-red-600 space-y-1', 'data-erro' => $campos]) }}>
        @foreach ((array) $messages as $message)
            <li>{{ $message }}</li>
        @endforeach
    </ul>
@endif
