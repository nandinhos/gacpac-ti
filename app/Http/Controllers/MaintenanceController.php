<?php

namespace App\Http\Controllers;

use App\Http\Resources\MaintenanceRecordResource;
use App\Models\Asset;
use App\Models\MaintenanceRecord;
use App\Services\MaintenanceService;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MaintenanceController extends Controller
{
    public function __construct(private readonly MaintenanceService $service) {}

    public function index(Request $request, Asset $asset): AnonymousResourceCollection
    {
        $this->authorize('maintenance.view');

        $records = $this->service->list(['asset_id' => $asset->id] + InputRules::listFilters($request, [
            'type' => ['sometimes', 'bail', 'nullable', 'string', 'max:255'],
        ]));

        return MaintenanceRecordResource::collection($records);
    }

    public function store(Request $request, Asset $asset): MaintenanceRecordResource
    {
        $this->authorize('maintenance.create');

        $validated = $request->validate(...MaintenanceService::apiRules());

        $validated['asset_id'] = $asset->id;

        return new MaintenanceRecordResource($this->service->create($validated));
    }

    public function show(Asset $asset, MaintenanceRecord $maintenanceRecord): MaintenanceRecordResource
    {
        $this->authorize('maintenance.view');

        return new MaintenanceRecordResource($maintenanceRecord->load('asset'));
    }

    public function update(Request $request, Asset $asset, MaintenanceRecord $maintenanceRecord): MaintenanceRecordResource
    {
        $this->authorize('maintenance.edit');

        // Na alteração cada campo é opcional e o par de datas é conferido pelo service.
        $rules = array_map(fn (array $rule) => ['sometimes', ...$rule], MaintenanceService::rules());
        $rules['next_maintenance_date'] = ['sometimes', 'nullable', ...InputRules::DATE];
        unset($rules['sector_id']);

        $validated = $request->validate($rules);

        return new MaintenanceRecordResource($this->service->update($maintenanceRecord, $validated));
    }

    public function destroy(Asset $asset, MaintenanceRecord $maintenanceRecord): JsonResponse
    {
        $this->authorize('maintenance.delete');

        $this->service->delete($maintenanceRecord);

        return response()->json(['message' => 'Registro de manutenção removido com sucesso.']);
    }

    public function upcoming(Request $request): AnonymousResourceCollection
    {
        $this->authorize('maintenance.view');

        $filters = InputRules::listFilters($request, [
            'days' => ['sometimes', 'bail', 'nullable', 'integer', 'between:0,3650'],
        ]);

        $records = $this->service->getUpcoming((int) ($filters['days'] ?? 30));

        return MaintenanceRecordResource::collection($records);
    }
}
