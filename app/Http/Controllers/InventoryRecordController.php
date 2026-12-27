<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreInventoryRecordRequest;
use App\Http\Requests\UpdateInventoryRecordRequest;
use App\Http\Resources\InventoryRecordResource;
use App\Models\InventoryRecord;
use App\Services\InventoryService;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class InventoryRecordController extends Controller
{
    public function __construct(private readonly InventoryService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', InventoryRecord::class);

        $records = $this->service->list(InputRules::listFilters($request, [
            'status' => ['sometimes', 'bail', 'nullable', Rule::in(['Em Andamento', InventoryService::DONE, 'Reaberto'])],
        ]));

        return InventoryRecordResource::collection($records);
    }

    public function store(StoreInventoryRecordRequest $request): InventoryRecordResource
    {
        $this->authorize('create', InventoryRecord::class);

        $data = $request->validated();
        $members = $data['selected_members'] ?? [];
        unset($data['selected_members']);

        return $this->resource($this->service->create($data, $members)->refresh());
    }

    public function show(InventoryRecord $inventoryRecord): InventoryRecordResource
    {
        $this->authorize('view', $inventoryRecord);

        return $this->resource($inventoryRecord);
    }

    public function update(UpdateInventoryRecordRequest $request, InventoryRecord $inventoryRecord): InventoryRecordResource
    {
        $this->authorize('update', $inventoryRecord);

        return $this->resource($this->service->update($inventoryRecord, $request->validated()));
    }

    public function destroy(InventoryRecord $inventoryRecord): JsonResponse
    {
        $this->authorize('delete', $inventoryRecord);

        $this->service->delete($inventoryRecord);

        return response()->json(['message' => 'Inventário excluído com sucesso.']);
    }

    public function complete(Request $request, InventoryRecord $inventoryRecord): InventoryRecordResource
    {
        $this->authorize('update', $inventoryRecord);

        $data = $request->validate(['notes' => ['nullable', 'string', 'max:2000']]);

        return $this->resource($this->service->complete($inventoryRecord, $data));
    }

    public function reopen(Request $request, InventoryRecord $inventoryRecord): InventoryRecordResource
    {
        $this->authorize('inventory.approve');

        $data = $request->validate(['justification' => ['required', 'string', 'min:5', 'max:255']]);

        return $this->resource($this->service->reopen($inventoryRecord, $data['justification']));
    }

    private function resource(InventoryRecord $record): InventoryRecordResource
    {
        return new InventoryRecordResource($record->load(['sector', 'responsibleUser', 'commissionMembers']));
    }
}
