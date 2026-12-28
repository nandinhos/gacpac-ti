<?php

namespace App\Http\Controllers;

use App\Enums\AssetStatus;
use App\Http\Resources\AssetResource;
use App\Models\Asset;
use App\Services\AssetService;
use App\Support\InputRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AssetController extends Controller
{
    public function __construct(private readonly AssetService $service) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('assets.view');

        $assets = $this->service->list(InputRules::listFilters($request));

        return AssetResource::collection($assets);
    }

    public function store(Request $request): AssetResource
    {
        $this->authorize('assets.create');

        $validated = $request->validate([
            'qr_code' => ['bail', 'required', 'string', 'max:255', 'unique:assets,qr_code'],
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['bail', 'nullable', 'string', 'max:255', Rule::unique('assets')->withoutTrashed()],
            'patrimony_number' => ['nullable', 'string', 'max:255'],
            'category_id' => ['bail', 'required', 'integer', Rule::exists('categories', 'id')->withoutTrashed()],
            'sector_id' => ['bail', 'required', 'integer', 'exists:sectors,id'],
            'status' => ['required', Rule::enum(AssetStatus::class)],
        ]);

        return new AssetResource($this->service->create($validated));
    }

    public function show(Asset $asset): AssetResource
    {
        $this->authorize('assets.view');

        return new AssetResource($asset->load(['assetCategory', 'sector']));
    }

    public function update(Request $request, Asset $asset): AssetResource
    {
        $this->authorize('assets.edit');

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['bail', 'nullable', 'string', 'max:255', Rule::unique('assets')->ignore($asset->id)->withoutTrashed()],
            'patrimony_number' => ['nullable', 'string', 'max:255'],
            'qr_code' => ['bail', 'sometimes', 'string', 'max:255', 'unique:assets,qr_code,'.$asset->id],
            'category_id' => ['bail', 'sometimes', 'integer', Rule::exists('categories', 'id')->withoutTrashed()],
            'sector_id' => ['bail', 'sometimes', 'integer', 'exists:sectors,id'],
            'status' => ['sometimes', Rule::enum(AssetStatus::class)],
        ]);

        return new AssetResource($this->service->update($asset, $validated));
    }

    public function destroy(Asset $asset): never
    {
        $this->authorize('assets.delete');

        // Ativo não se exclui: descarrega-se, e a API não recebe o documento.
        throw ValidationException::withMessages(['asset' => AssetService::ONLY_BY_DISCHARGE]);
    }

    public function getByQrCode(string $qrCode): AssetResource
    {
        $this->authorize('assets.view');

        return new AssetResource($this->service->findByQrCode($qrCode));
    }

    public function nextQrCode(): JsonResponse
    {
        $this->authorize('assets.create');

        return response()->json(['qr_code' => $this->service->getNextQrCode()]);
    }
}
