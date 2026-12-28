<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustodyLogRequest;
use App\Http\Requests\UpdateCustodyLogRequest;
use App\Http\Resources\CustodyLogResource;
use App\Models\CustodyLog;
use App\Services\CustodyService;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class CustodyLogController extends Controller
{
    public function __construct(private readonly CustodyService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CustodyLog::class);

        $logs = $this->service->list(InputRules::listFilters($request, [
            'status' => ['sometimes', 'bail', 'nullable', Rule::in(['open', 'closed'])],
        ]));

        return CustodyLogResource::collection($logs);
    }

    public function store(StoreCustodyLogRequest $request): CustodyLogResource
    {
        $this->authorize('create', CustodyLog::class);

        $data = $request->validated();

        $log = $this->service->create([
            'user_id' => $data['userId'],
            'checkout_date' => $data['checkoutDate'],
            'term_url' => $data['termUrl'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], $data['assetIds']);

        return new CustodyLogResource($log->load(['assets', 'user']));
    }

    public function show(CustodyLog $custodyLog): CustodyLogResource
    {
        $this->authorize('view', $custodyLog);

        return new CustodyLogResource($custodyLog->load(['assets', 'user']));
    }

    public function update(UpdateCustodyLogRequest $request, CustodyLog $custodyLog): CustodyLogResource
    {
        $this->authorize('update', $custodyLog);

        $columns = ['notes' => 'notes', 'termUrl' => 'term_url'];
        $data = [];

        foreach ($request->validated() as $field => $value) {
            $data[$columns[$field]] = $value;
        }

        return new CustodyLogResource($this->service->update($custodyLog, $data)->load(['assets', 'user']));
    }

    public function destroy(CustodyLog $custodyLog): JsonResponse
    {
        $this->authorize('delete', $custodyLog);

        $this->service->delete($custodyLog);

        return response()->json(['message' => 'Cautela removida com sucesso.']);
    }

    public function checkin(Request $request, CustodyLog $custodyLog): CustodyLogResource
    {
        $this->authorize('update', $custodyLog);

        $reason = $request->input('reason');
        $reason = $this->service->validReason(is_string($reason) ? $reason : null);

        return new CustodyLogResource($this->service->checkin($custodyLog, $reason)->load(['assets', 'user']));
    }

    public function nextNumber(): JsonResponse
    {
        $this->authorize('create', CustodyLog::class);

        return response()->json(['number' => $this->service->getNextNumber()]);
    }
}
