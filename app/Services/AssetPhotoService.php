<?php

namespace App\Services;

use App\Enums\PhotoMoment;
use App\Models\Asset;
use App\Models\AssetPhoto;
use App\Models\MaintenanceRecord;
use App\Models\User;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Único lugar que envia, exclui e anula foto de ativo.
 */
class AssetPhotoService
{
    public const MAX_KB = 10240;

    public const RULES = ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB];

    /** @var list<string> arquivos gravados dentro da transação em curso */
    private array $written = [];

    /**
     * @return array<string, string>
     */
    public static function messages(string $attribute): array
    {
        return [
            "{$attribute}.*.image" => 'O arquivo deve ser uma imagem.',
            "{$attribute}.*.mimes" => 'Formato inválido. Use JPG, JPEG, PNG ou WEBP.',
            "{$attribute}.*.max" => 'A imagem não pode ultrapassar 10 MB.',
        ];
    }

    /**
     * Roda a gravação numa transação; se ela falhar, os arquivos que enviou saem do disco,
     * porque arquivo não volta com rollback.
     */
    public function transaction(Closure $callback): mixed
    {
        $outer = $this->written;
        $this->written = [];

        try {
            $result = DB::transaction($callback);
            $this->written = [...$outer, ...$this->written];

            return $result;
        } catch (Throwable $e) {
            Storage::disk('local')->delete($this->written);
            $this->written = $outer;

            throw $e;
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @param  array<string, mixed>  $attributes  legenda ou, na evidência, momento e origem
     * @param  string  $field  nome do campo nos erros de validação
     */
    public function store(Asset $asset, array $files, array $attributes = [], string $field = 'photos'): void
    {
        Validator::make([$field => $files], [
            $field => ['array'],
            "{$field}.*" => ['required', ...self::RULES],
        ], self::messages($field))->validate();

        $this->transaction(function () use ($asset, $files, $attributes) {
            foreach ($files as $file) {
                $path = $file->store('asset-photos/'.$asset->id, 'local');

                if ($path === false) {
                    throw new RuntimeException('Não foi possível gravar a foto no disco.');
                }

                $this->written[] = $path;

                AssetPhoto::create($attributes + [
                    'asset_id' => $asset->id,
                    'url' => $path,
                    'uploaded_at' => now(),
                    'mime_type' => $file->getMimeType(),
                    'is_primary' => ! $asset->photos()->whereNull('annulled_at')->exists(),
                    'file_size' => $file->getSize(),
                    'user_id' => auth()->id(),
                ]);
            }
        });
    }

    public function setPrimary(Asset $asset, int $photoId): void
    {
        $photo = $asset->photos()->whereNull('annulled_at')->findOrFail($photoId);

        DB::transaction(function () use ($asset, $photo) {
            AssetPhoto::where('asset_id', $asset->id)->where('is_primary', true)->whereKeyNot($photo->id)->get()
                ->each->update(['is_primary' => false]);
            $photo->update(['is_primary' => true]);
        });
    }

    /** Só a foto comum. */
    public function delete(AssetPhoto $photo): void
    {
        if ($photo->isEvidence()) {
            throw ValidationException::withMessages([
                'photo' => 'Foto de evidência não é excluída: anule, informando o motivo.',
            ]);
        }

        $path = $photo->url;
        $wasPrimary = $photo->is_primary;
        $photo->delete();

        if ($wasPrimary) {
            $this->promote($photo->asset_id);
        }

        // O arquivo só sai depois da resposta: apagado antes, o morph do Livewire recebe 403.
        defer(fn () => Storage::disk('local')->delete($path))->always();
    }

    /** Anular esta foto deixaria um upgrade válido sem nenhuma foto de depois? */
    public function needsReplacement(AssetPhoto $photo): bool
    {
        return $photo->moment === PhotoMoment::DEPOIS
            && MaintenanceRecord::whereKey($photo->maintenance_record_id)->whereNull('annulled_at')->exists()
            && ! AssetPhoto::where('maintenance_record_id', $photo->maintenance_record_id)
                ->where('moment', PhotoMoment::DEPOIS)
                ->whereNull('annulled_at')
                ->whereKeyNot($photo->id)
                ->exists();
    }

    /**
     * Anula a evidência. A última "depois" de um upgrade válido só sai com outra no lugar.
     */
    public function annul(AssetPhoto $photo, User $author, ?string $reason, ?UploadedFile $replacement = null): void
    {
        $reason = Str::trim((string) $reason);

        Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:1000']], [
            'reason.required' => 'Informe o motivo da anulação.',
        ], ['reason' => 'motivo'])->validate();

        $this->transaction(function () use ($photo, $author, $reason, $replacement) {
            $asset = Asset::withTrashed()->lockForUpdate()->findOrFail($photo->asset_id);
            // Relida com o ativo travado: duas anulações ao mesmo tempo não passam as duas.
            $current = AssetPhoto::findOrFail($photo->id);

            if (! $current->isEvidence() || $current->annulled_at) {
                throw ValidationException::withMessages(['reason' => 'Só uma foto de evidência ainda válida pode ser anulada.']);
            }

            $needed = $this->needsReplacement($current);

            if ($needed && ! $replacement) {
                throw ValidationException::withMessages([
                    'replacement' => 'Esta é a única foto "depois" do upgrade. Envie outra no lugar.',
                ]);
            }

            $wasPrimary = $current->is_primary;
            $current->annul($author, $reason);

            if ($needed) {
                $this->store($asset, [$replacement], [
                    'moment' => PhotoMoment::DEPOIS,
                    'maintenance_record_id' => $current->maintenance_record_id,
                    'user_id' => $author->id,
                ], 'replacement');
            }

            if ($wasPrimary) {
                $this->promote($asset->id);
            }
        });
    }

    private function promote(int $assetId): void
    {
        $query = AssetPhoto::where('asset_id', $assetId)->whereNull('annulled_at');

        if (! (clone $query)->where('is_primary', true)->exists()) {
            $query->oldest('id')->first()?->update(['is_primary' => true]);
        }
    }
}
