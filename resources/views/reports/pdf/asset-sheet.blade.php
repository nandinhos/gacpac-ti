@extends('reports.pdf.layout')

@section('content')
    @php($money = fn ($value) => 'R$ '.number_format((float) $value, 2, ',', '.'))

    {{-- A ficha passa de uma página: o rodapé fica na margem, sem riscar a última linha. --}}
    <style>
        @page { margin-bottom: 2cm; }
        footer { bottom: -1.3cm; }
    </style>

    <div style="text-align: right;">
        <img src="{{ $labelQr }}" style="width: 2.5cm; height: 2.5cm;" alt="QR Code {{ $asset->labelCode() }}">
        <div style="font-size: 8pt;">{{ $asset->labelCode() }}</div>
    </div>

    <h3>Dados oficiais</h3>
    <table>
        <tbody>
            @foreach([
                'Descrição' => $asset->name,
                'BMP (patrimônio)' => $asset->patrimony_number,
                'Número de série' => $asset->serial_number,
                'Marca' => $asset->brand,
                'Modelo' => $asset->model,
                'Código QR' => $asset->qr_code,
                'Tipo' => $asset->type,
                'Categoria' => $asset->category_name,
                'Setor' => $asset->sector?->name,
                'Status' => $asset->status->label(),
            ] as $label => $value)
                <tr>
                    <th style="width: 30%">{{ $label }}</th>
                    <td>{{ $value ?: 'não informado' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($discharge)
        <h3>Descarga</h3>
        <table>
            <tbody>
                @foreach(array_filter([
                    'Motivo' => $discharge->reason->label(),
                    'Data e autor' => $discharge->created_at->format('d/m/Y H:i').' · '.$discharge->author->name,
                    'Justificativa' => $discharge->justification,
                    'Números liberados' => $discharge->releasedNumbers(),
                    'Documento' => $discharge->document_name,
                    'SHA-256 do documento' => $discharge->sha256,
                ]) as $label => $value)
                    <tr>
                        <th style="width: 30%">{{ $label }}</th>
                        <td style="word-wrap: break-word;">{{ $value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if($asset->isComputer())
        <h3>Configuração</h3>
        <table>
            <thead>
                <tr>
                    <th style="width: 30%">Componente</th>
                    <th style="width: 35%">De fábrica</th>
                    <th style="width: 35%">Atual</th>
                </tr>
            </thead>
            <tbody>
                @foreach($components as $component)
                    <tr>
                        <td>{{ $component->label() }}</td>
                        <td>{{ $state[$component->value]['factory'] ?? 'não informada' }}</td>
                        <td>{{ $state[$component->value]['current'] ?? 'não informada' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h3>Upgrades válidos</h3>
    <table>
        <thead>
            <tr>
                <th style="width: 15%">Data</th>
                <th style="width: 65%">O que foi feito</th>
                <th style="width: 20%; text-align: right;">Custo</th>
            </tr>
        </thead>
        <tbody>
            @forelse($upgrades as $upgrade)
                <tr>
                    <td>{{ $upgrade->date->format('d/m/Y') }}</td>
                    <td>
                        {{ $upgrade->description }}
                        @forelse($upgradeLines->get($upgrade->id, collect())->filter(fn ($line) => ! $line['change']->annulled_at) as $line)
                            <div>{{ $line['change']->component->label() }}: {{ $line['before'] ?? 'não informada' }} <span style="font-family: 'DejaVu Sans';">&rarr;</span> {{ $line['change']->value }}</div>
                        @empty
                            <div><em>Registro antigo</em></div>
                        @endforelse
                        @if($upgrade->parts_replaced)
                            <div>Outras peças: {{ $upgrade->parts_replaced }}</div>
                        @endif
                        @if($upgrade->performed_by)
                            <div>Responsável: {{ $upgrade->performed_by }}</div>
                        @endif
                    </td>
                    <td style="text-align: right;">{{ $upgrade->cost !== null ? $money($upgrade->cost) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">Nenhum upgrade.</td></tr>
            @endforelse
            @if($upgrades->isNotEmpty())
                <tr>
                    <th colspan="2" style="text-align: right;">Custo total de upgrades</th>
                    <th style="text-align: right;">{{ $money($upgrades->sum('cost')) }}</th>
                </tr>
            @endif
        </tbody>
    </table>

    <h3>Levantamentos válidos</h3>
    <table>
        <thead>
            <tr>
                <th style="width: 15%">Data</th>
                <th style="width: 25%">Componente</th>
                <th style="width: 40%">Encontrado</th>
                <th style="width: 20%">Autor</th>
            </tr>
        </thead>
        <tbody>
            @forelse($surveys as $line)
                <tr>
                    <td>{{ $line['change']->date->format('d/m/Y') }}</td>
                    <td>{{ $line['change']->component->label() }}</td>
                    <td>{{ $line['change']->value }}</td>
                    <td>{{ $line['change']->author?->name }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Nenhum levantamento.</td></tr>
            @endforelse
        </tbody>
    </table>

    {{-- O título vai no mesmo bloco da primeira fileira: não fica sozinho no fim da página. --}}
    @foreach(['Fotos do item' => $itemPhotos, 'Fotos de evidência' => $photos] as $heading => $items)
        @forelse(array_chunk($items, 3) as $row)
            <div style="page-break-inside: avoid;">
                @if($loop->first)
                    <h3>{{ $heading }}</h3>
                @endif
                @foreach($row as $item)
                    @php($label = $item['photo']->moment?->label() ?? $item['photo']->caption)
                    <div style="display: inline-block; width: 31%; margin: 0 1% 10px 0; vertical-align: top;">
                        @if($item['image'])
                            <img src="{{ $item['image'] }}" style="width: 100%;" alt="Foto {{ $label }}">
                        @else
                            <div style="border: 1px solid #ddd; padding: 20px;">Imagem indisponível na ficha: abra a foto no sistema.</div>
                        @endif
                        <div style="font-size: 8pt;">
                            @if($label) {{ $label }} &middot; @endif {{ $item['photo']->uploaded_at->format('d/m/Y H:i') }}
                            @if($item['photo']->author) &middot; {{ $item['photo']->author->name }} @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @empty
            <div style="page-break-inside: avoid;">
                <h3>{{ $heading }}</h3>
                <p>{{ $heading === 'Fotos do item' ? 'Nenhuma foto do item.' : 'Nenhuma foto de evidência.' }}</p>
            </div>
        @endforelse
    @endforeach
@endsection
