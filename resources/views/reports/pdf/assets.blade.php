@extends('reports.pdf.layout')

@section('content')
    <div class="summary-box">
        <strong>Filtros Aplicados:</strong>
        @if(empty($filters['category_id']) && empty($filters['status']))
            Nenhum (ativos na carga)
        @else
            @if(!empty($categoryName)) Categoria: {{ $categoryName }} @endif
            @if(!empty($filters['status'])) Status: {{ \App\Enums\AssetStatus::tryFrom($filters['status'])?->label() ?? 'Todos, com baixados' }} @endif
        @endif
        <br>
        <strong>Total de Registros:</strong> {{ $assets->count() }}
        <br>
        <strong>Valor Total:</strong> R$ {{ number_format($assets->sum('purchase_value'), 2, ',', '.') }}
    </div>

    <table>
        <thead>
            <tr>
                <th style="width: 10%">BMP (patrimônio)</th>
                <th style="width: 30%">Ativo / Descrição</th>
                <th style="width: 15%">Categoria</th>
                <th style="width: 15%">Localização</th>
                <th style="width: 10%">Status</th>
                <th style="width: 10%">Aquisição</th>
                <th style="width: 10%; text-align: right;">Valor</th>
            </tr>
        </thead>
        <tbody>
            @forelse($assets as $asset)
                <tr>
                    <td>{{ $asset->patrimony_number ?? '-' }}</td>
                    <td>
                        <strong>{{ $asset->name }}</strong>
                        <br>
                        <span style="font-size: 8pt; color: #666;">NS: {{ $asset->serial_number ?? 'N/A' }}</span>
                    </td>
                    <td>{{ $asset->category_name ?? '-' }}</td>
                    <td>{{ $asset->sector->name ?? '-' }}</td>
                    <td>
                        <span class="badge" style="{{ $asset->status->pdfStyle() }}">{{ $asset->status->label() }}</span>
                    </td>
                    <td>{{ $asset->acquisition_date ? \Carbon\Carbon::parse($asset->acquisition_date)->format('d/m/Y') : '-' }}</td>
                    <td style="text-align: right;">{{ $asset->purchase_value ? 'R$ ' . number_format($asset->purchase_value, 2, ',', '.') : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" style="text-align: center; padding: 20px;">Nenhum ativo encontrado para os filtros selecionados.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
