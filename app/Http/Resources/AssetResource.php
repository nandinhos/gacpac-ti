<?php

namespace App\Http\Resources;

use App\Services\AssetConfigurationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'model' => $this->model,
            'brand' => $this->brand,
            'serial_number' => $this->serial_number,
            'patrimony_number' => $this->patrimony_number,
            'qr_code' => $this->qr_code,
            'status' => $this->status,
            'category_id' => $this->category_id,
            'category' => $this->relationLoaded('assetCategory') ? new CategoryResource($this->assetCategory) : null,
            'sector_id' => $this->sector_id,
            'sector' => $this->relationLoaded('sector') ? new SectorResource($this->getRelation('sector')) : null,
            // Só na consulta de um ativo, e só leitura.
            'configuration' => $this->when(
                $request->routeIs('api.assets.show', 'api.assets.by-qr') && $this->isComputer(),
                fn () => $this->configuration(),
            ),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }

    /**
     * @return array{factory: array<string, ?string>, current: array<string, ?string>}
     */
    private function configuration(): array
    {
        $state = app(AssetConfigurationService::class)->state($this->resource);

        return [
            'factory' => array_map(fn (array $line) => $line['factory'], $state),
            'current' => array_map(fn (array $line) => $line['current'], $state),
        ];
    }
}
