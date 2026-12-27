<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSectorRequest;
use App\Http\Requests\UpdateSectorRequest;
use App\Models\Sector;
use App\Services\SectorService;
use App\Support\InputRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SectorController extends Controller
{
    // "_v2": a chave antiga pode conter a Collection gravada antes do Laravel 13.
    private const CACHE_KEY = 'sectors_list_v2';

    public function __construct(private SectorService $service) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Sector::class);
        InputRules::listFilters($request);

        // Cache por 1 hora, em array: o cache não reconstrói objetos (serializable_classes).
        return Cache::remember(self::CACHE_KEY, 3600, fn () => $this->service->all()->toArray());
    }

    public function store(StoreSectorRequest $request)
    {
        $this->authorize('create', Sector::class);

        try {
            $sector = $this->service->create($request->validated());

            // Limpar cache de setores
            Cache::forget(self::CACHE_KEY);

            return response()->json([
                'message' => 'Setor criado com sucesso',
                'data' => $sector,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Erro ao criar setor',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function show(Sector $sector)
    {
        $this->authorize('view', $sector);

        return $sector;
    }

    public function update(UpdateSectorRequest $request, Sector $sector)
    {
        $this->authorize('update', $sector);

        $sector = $this->service->update($sector, $request->validated());

        // Limpar cache de setores
        Cache::forget(self::CACHE_KEY);

        return $sector;
    }

    public function destroy(Sector $sector)
    {
        $this->authorize('delete', $sector);

        $this->service->delete($sector);

        // Limpar cache de setores
        Cache::forget(self::CACHE_KEY);

        return response()->json(['message' => 'Deleted']);
    }
}
