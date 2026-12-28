<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Enums\MaintenanceType;
use App\Models\Asset;
use App\Models\Category;
use App\Models\MaintenanceRecord;
use App\Models\User;
use App\Services\AssetSheetService;
use App\Support\InputRules;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReportController extends Controller
{
    public function assets(Request $request)
    {
        $this->authorize('reports.view');

        $filters = $this->filters($request, [
            'category_id' => ['bail', 'nullable', 'integer', 'exists:categories,id'],
            'status' => ['bail', 'nullable', Rule::enum(AssetStatus::class)],
        ]);

        $query = Asset::query()->with(['assetCategory', 'sector']);

        if (! empty($filters['category_id'])) {
            $query->where('category_id', $filters['category_id']);
        }

        // Sem filtro, só o que está na carga.
        empty($filters['status']) ? $query->inCharge() : $query->where('status', $filters['status']);

        // Ordenação padrão
        $assets = $query->orderBy('name')->get();

        $pdf = Pdf::loadView('reports.pdf.assets', [
            'assets' => $assets,
            'title' => 'Relatório Geral de Ativos',
            'filters' => $filters,
            'categoryName' => empty($filters['category_id'])
                ? null
                : Category::withTrashed()->find($filters['category_id'])?->name,
        ]);

        return $pdf->stream('relatorio-ativos-'.now()->format('YmdHis').'.pdf');
    }

    /** Ficha de um ativo: vale para quem vê o ativo, não exige a permissão de relatórios. */
    public function sheet(Asset $asset, AssetSheetService $sheets)
    {
        $this->authorize('view', $asset);

        // Decodificar várias fotos grandes passa dos 128 MB padrão.
        ini_set('memory_limit', '512M');

        $pdf = Pdf::loadView('reports.pdf.asset-sheet', $sheets->data($asset) + ['title' => 'Ficha do Ativo']);

        return $pdf->stream('ficha-ativo-'.$asset->id.'.pdf');
    }

    public function maintenance(Request $request)
    {
        $this->authorize('reports.view');

        $filters = $this->filters($request, [
            'asset_id' => ['bail', 'nullable', 'integer'],
            'type' => ['bail', 'nullable', Rule::enum(MaintenanceType::class)],
            'start_date' => ['bail', 'nullable', 'date_format:Y-m-d', ...InputRules::DATE],
            'end_date' => ['bail', 'nullable', 'date_format:Y-m-d', ...InputRules::DATE],
        ]);

        $query = MaintenanceRecord::query()->with(['asset']);

        if (! empty($filters['asset_id'])) {
            $query->where('asset_id', $filters['asset_id']);
        }

        if (! empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (! empty($filters['start_date'])) {
            $query->whereDate('date', '>=', $filters['start_date']);
        }

        if (! empty($filters['end_date'])) {
            $query->whereDate('date', '<=', $filters['end_date']);
        }

        $records = $query->orderBy('date', 'desc')->get();

        $pdf = Pdf::loadView('reports.pdf.maintenance', [
            'records' => $records,
            'title' => 'Relatório de Manutenção',
            'filters' => $filters,
        ]);

        return $pdf->stream('relatorio-manutencao-'.now()->format('YmdHis').'.pdf');
    }

    public function term(Request $request)
    {
        $this->authorize('reports.view');

        $filters = $this->filters($request, [
            'user_id' => ['bail', 'required', 'integer', 'exists:users,id'],
        ]);

        $user = User::find($filters['user_id']);

        // Buscar ativos sob a guarda deste usuário
        // Assumindo que Asset tem custodian_user_id
        $assets = Asset::where('custodian_user_id', $user->id)
            ->with(['assetCategory', 'sector'])
            ->orderBy('category_id') // Agrupar por categoria é útil
            ->orderBy('name')
            ->get();

        $pdf = Pdf::loadView('reports.pdf.term', [
            'user' => $user,
            'assets' => $assets,
            'title' => 'Termo de Responsabilidade',
            'date' => now(),
        ]);

        return $pdf->stream('termo-responsabilidade-'.Str::slug($user->name).'-'.now()->format('Ymd').'.pdf');
    }

    /**
     * Filtro inválido volta à tela de relatórios com a mensagem; a geração abre em outra aba.
     */
    private function filters(Request $request, array $rules): array
    {
        $validator = Validator::make($request->query(), $rules);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(route('reports.index'));
        }

        return $validator->validated();
    }
}
