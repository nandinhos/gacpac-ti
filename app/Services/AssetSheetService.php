<?php

namespace App\Services;

use App\Enums\ConfigurationComponent;
use App\Enums\ConfigurationSource;
use App\Models\Asset;
use App\Models\AssetPhoto;
use Illuminate\Support\Facades\Storage;

/**
 * O que vai para a ficha do ativo em PDF. Só o que vale: anulado não entra.
 */
class AssetSheetService
{
    /** Foto de celular inteira estoura a memória do gerador de PDF; a ficha leva uma miniatura. */
    private const PHOTO_WIDTH = 480;

    private const MAX_PIXELS = 50_000_000;

    public function __construct(
        private readonly AssetConfigurationService $configurations,
        private readonly AssetLabelService $labels,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Asset $asset): array
    {
        $lines = $this->configurations->upgradeLines($asset);
        $surveys = $this->configurations->history($asset)
            ->filter(fn (array $line) => $line['change']->source === ConfigurationSource::LEVANTAMENTO && ! $line['change']->annulled_at)
            ->reverse()
            ->values();

        $upgrades = $asset->maintenanceRecords()
            ->where('is_upgrade', true)
            ->whereNull('annulled_at')
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        return [
            'asset' => $asset->loadMissing(['sector', 'assetCategory']),
            'discharge' => $asset->isDischarged() ? $asset->discharge()->with('author')->first() : null,
            'components' => ConfigurationComponent::cases(),
            'labelQr' => $this->labels->qr($asset),
            'state' => $asset->isComputer() ? $this->configurations->state($asset) : [],
            'upgrades' => $upgrades,
            'upgradeLines' => $lines,
            'surveys' => $surveys,
            'itemPhotos' => $this->itemPhotos($asset),
            'photos' => $this->photos($asset),
        ];
    }

    /**
     * Fotos comuns, da aba Fotos; a principal vem primeiro.
     *
     * @return array<int, array{photo: AssetPhoto, image: ?string}>
     */
    private function itemPhotos(Asset $asset): array
    {
        return $asset->photos()
            ->whereNull('moment')
            ->with('author')
            ->reorder('is_primary', 'desc')
            ->orderBy('uploaded_at')
            ->orderBy('id')
            ->get()
            ->map(fn (AssetPhoto $photo) => ['photo' => $photo, 'image' => $this->thumbnail($photo->url)])
            ->all();
    }

    /**
     * Fotos de evidência, de upgrade ou levantamento.
     *
     * @return array<int, array{photo: AssetPhoto, image: ?string}>
     */
    private function photos(Asset $asset): array
    {
        // A foto do levantamento fica na primeira linha dele, mas vale enquanto restar qualquer linha válida.
        $valid = $asset->configurationChanges()->whereNull('annulled_at')->get()
            ->map(fn ($change) => $change->survey_change_id ?? $change->id);

        return $asset->photos()
            ->whereNotNull('moment')
            ->whereNull('annulled_at')
            // Foto de um upgrade ou levantamento anulado não prova mais nada.
            ->where(fn ($query) => $query->whereNull('maintenance_record_id')
                ->orWhereHas('maintenanceRecord', fn ($record) => $record->whereNull('annulled_at')))
            ->where(fn ($query) => $query->whereNull('asset_configuration_change_id')
                ->orWhereIn('asset_configuration_change_id', $valid))
            ->with('author')
            ->orderBy('uploaded_at')
            ->orderBy('id')
            ->get()
            ->map(fn (AssetPhoto $photo) => ['photo' => $photo, 'image' => $this->thumbnail($photo->url)])
            ->all();
    }

    /** Null quando o arquivo falta ou o servidor não lê o formato (o GD daqui não lê WebP). */
    private function thumbnail(string $path): ?string
    {
        $contents = Storage::disk('local')->get($path);
        $size = $contents ? @getimagesizefromstring($contents) : false;

        if (! $size || $size[0] * $size[1] > self::MAX_PIXELS || ($size[2] === IMAGETYPE_WEBP && ! function_exists('imagecreatefromwebp'))) {
            return null;
        }

        $image = @imagecreatefromstring($contents);

        if (! $image) {
            return null;
        }

        if (imagesx($image) > self::PHOTO_WIDTH) {
            $image = imagescale($image, self::PHOTO_WIDTH);
        }

        // Celular grava a foto deitada e anota o giro; o GD não aplica sozinho.
        $orientation = $size[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')
            ? (@exif_read_data('data://image/jpeg;base64,'.base64_encode($contents))['Orientation'] ?? 1)
            : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

        if ($angle) {
            $image = imagerotate($image, $angle, 0);
        }

        ob_start();
        imagejpeg($image, null, 80);

        return 'data:image/jpeg;base64,'.base64_encode(ob_get_clean());
    }
}
