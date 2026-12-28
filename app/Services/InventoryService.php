<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\InventoryAsset;
use App\Models\InventoryRecord;
use App\Models\User;
use App\Notifications\InventoryAssignedNotification;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Travas do inventário, as mesmas na tela e na API: concluído não muda nem é excluído, e só o
 * concluído é reaberto, com justificativa registrada.
 */
class InventoryService
{
    public const DONE = 'Concluído';

    public function list(array $filters = []): LengthAwarePaginator
    {
        return InventoryRecord::query()
            ->with(['sector', 'responsibleUser'])
            ->when(isset($filters['sector_id']), fn ($q) => $q->where('sector_id', $filters['sector_id']))
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->latest()
            ->latest('id')
            ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * @param  array<int, int|string>  $memberIds
     */
    public function create(array $data, array $memberIds = []): InventoryRecord
    {
        $record = DB::transaction(function () use ($data, $memberIds) {
            $record = InventoryRecord::create($data + ['status' => 'Em Andamento']);

            if ($record->is_commission) {
                $record->commissionMembers()->attach($memberIds);
                $record->auditList('comissao', [], $record->commissionMembers()->get()->map(fn (User $user) => "#{$user->id} {$user->name}")->all());
            }

            return $record;
        });

        // Dados de exemplo não avisam ninguém, e falha de notificação não desfaz o inventário
        try {
            if (empty($data['is_demo'])) {
                User::find($record->responsible_user_id)?->notify(new InventoryAssignedNotification($record));
            }
        } catch (\Exception $e) {
            Log::warning('Failed to send inventory notification: '.$e->getMessage());
        }

        return $record;
    }

    public function update(InventoryRecord $record, array $data): InventoryRecord
    {
        $this->ensureOpen($record, 'Inventários concluídos não podem ser alterados.');

        $record->update($data);

        return $record->fresh();
    }

    public function delete(InventoryRecord $record): void
    {
        $this->ensureOpen($record, 'Inventários concluídos não podem ser excluídos.');

        $record->delete();
    }

    /**
     * Marca o ativo como conferido uma única vez: a trava no inventário segura duas leituras simultâneas.
     *
     * @return bool falso se ele já estava conferido
     */
    public function register(InventoryRecord $record, Asset $asset): bool
    {
        return DB::transaction(function () use ($record, $asset) {
            $this->ensureOpen(
                InventoryRecord::lockForUpdate()->findOrFail($record->id),
                'Inventários concluídos não podem ser alterados.',
            );

            return InventoryAsset::firstOrCreate(['inventory_id' => $record->id, 'asset_id' => $asset->id])
                ->wasRecentlyCreated;
        });
    }

    public function complete(InventoryRecord $record, array $data = []): InventoryRecord
    {
        $this->ensureOpen($record, 'Este inventário já foi concluído.');

        $record->update($data + ['status' => self::DONE, 'end_date' => now()]);

        return $record->fresh();
    }

    public function reopen(InventoryRecord $record, string $justification): InventoryRecord
    {
        if ($record->status !== self::DONE) {
            throw ValidationException::withMessages(['status' => 'Só um inventário concluído pode ser reaberto.']);
        }

        DB::transaction(function () use ($record, $justification) {
            $record->update(['status' => 'Reaberto', 'end_date' => null]);

            $record->reopenHistory()->create([
                'reopened_by_user_id' => auth()->id(),
                'reopened_at' => now(),
                'justification' => $justification,
            ]);
        });

        return $record->fresh();
    }

    private function ensureOpen(InventoryRecord $record, string $message): void
    {
        if ($record->status === self::DONE) {
            throw ValidationException::withMessages(['status' => $message]);
        }
    }
}
