<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustodyLogRequest;
use App\Http\Resources\CustodyLogResource;
use App\Models\CustodyLog;
use App\Services\CustodyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustodyLogController extends Controller
{
    public function __construct(private readonly CustodyService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', CustodyLog::class);

        $logs = $this->service->list($request->only(['sector_id', 'user_id', 'status', 'per_page']));

        return CustodyLogResource::collection($logs);
    }

    public function store(StoreCustodyLogRequest $request): CustodyLogResource
    {
        $this->authorize('create', CustodyLog::class);

        $log = $this->service->create($request->only([
            'cautela_number', 'user_id', 'checkout_date', 'term_url', 'notes',
        ]));

        $log->assets()->attach($request->validated()['assetIds']);

        return new CustodyLogResource($log->load(['assets', 'user']));
    }

    public function show(CustodyLog $custodyLog): CustodyLogResource
    {
        $this->authorize('view', $custodyLog);

        return new CustodyLogResource($custodyLog->load(['assets', 'user']));
    }

    public function checkin(CustodyLog $custodyLog): CustodyLogResource
    {
        $this->authorize('update', $custodyLog);

        return new CustodyLogResource($this->service->checkin($custodyLog));
    }

    public function nextNumber(): JsonResponse
    {
        $this->authorize('create', CustodyLog::class);

        return response()->json(['number' => $this->service->getNextNumber()]);
    }
}
