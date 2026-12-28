<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Etiquetas de ativos</title>
    {{-- Posições fixas: nada empurra nada, e o que não cabe é cortado dentro da própria etiqueta. --}}
    @php($qr = min($width - 4, $height - 17))
    <style>
        @page { margin: 10mm; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #000; }
        .folha { position: relative; height: 276mm; page-break-after: always; }
        .folha:last-child { page-break-after: auto; }
        .etiqueta { position: absolute; width: {{ $width }}mm; height: {{ $height }}mm; overflow: hidden; }
        .qr { position: absolute; top: 1mm; left: {{ ($width - $qr) / 2 }}mm; width: {{ $qr }}mm; height: {{ $qr }}mm; }
        .descricao, .numero { position: absolute; left: 2mm; width: {{ $width - 4 }}mm; overflow: hidden; text-align: center; word-wrap: break-word; }
        .descricao { top: {{ $qr + 1.5 }}mm; height: 7mm; font-size: 7pt; line-height: 1; }
        .numero { top: {{ $qr + 9 }}mm; height: 6mm; font-size: 10pt; font-weight: bold; line-height: 1; }
        .numero.longo { font-size: 6pt; }
    </style>
</head>
<body>
    @foreach($pages as $page)
        <div class="folha">
            @foreach($page as $i => $label)
                <div class="etiqueta" style="left: {{ ($i % $columns) * $width }}mm; top: {{ intdiv($i, $columns) * $height }}mm;">
                    <img class="qr" src="{{ $label['qr'] }}" alt="QR Code {{ $label['code'] }}">
                    <div class="descricao">{{ \Illuminate\Support\Str::limit($label['asset']->name, 70) }}</div>
                    <div @class(['numero', 'longo' => mb_strlen($label['code']) > 22])>{{ $label['code'] }}</div>
                </div>
            @endforeach
        </div>
    @endforeach
</body>
</html>
