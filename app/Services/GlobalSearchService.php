<?php

namespace App\Services;

use App\Models\Asset;
use App\Models\CustodyLog;
use App\Models\User;
use App\Support\InputRules;
use Illuminate\Support\Facades\Gate;

/**
 * Busca do cabeçalho. Cada grupo só é consultado para quem pode ver aquele registro.
 */
class GlobalSearchService
{
    public const MIN_LENGTH = 2;

    public const PER_GROUP = 5;

    /** Devolve nulo quando o texto não serve para buscar. */
    public function term(mixed $value): ?string
    {
        if (! is_scalar($value) || ! InputRules::isText((string) $value)) {
            return null;
        }

        $term = trim((string) $value);

        return mb_strlen($term) >= self::MIN_LENGTH && mb_strlen($term) <= 255 ? $term : null;
    }

    /**
     * @return array<string, list<array{label: string, detail: string, url: string, newTab: bool}>> só os grupos com resultado
     */
    public function search(User $user, string $term): array
    {
        // `%` e `_` digitados são texto, não curinga.
        $like = '%'.addcslashes($term, '\\%_').'%';
        $gate = Gate::forUser($user);

        return array_filter([
            'Ativos' => $gate->allows('viewAny', Asset::class) ? $this->assets($user, $term, $like) : [],
            'Cautelas' => $gate->allows('viewAny', CustodyLog::class) ? $this->custodyLogs($like) : [],
            'Militares' => $gate->allows('viewAny', User::class) ? $this->users($like) : [],
        ]);
    }

    private function assets(User $user, string $term, string $like): array
    {
        return Asset::query()
            ->where(fn ($query) => $query
                ->whereLike('patrimony_number', $like)
                ->orWhereLike('qr_code', $like)
                ->orWhereLike('serial_number', $like)
                ->orWhereLike('name', $like))
            // O BMP digitado por inteiro vem antes dos que só o contêm.
            ->orderByRaw('case when lower(patrimony_number) = ? then 0 else 1 end', [mb_strtolower($term)])
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(function (Asset $asset) use ($user) {
                // A tela do ativo que não é computador exige editar; quem só vê recebe a ficha em PDF.
                $hasScreen = $user->can($asset->isComputer() ? 'view' : 'update', $asset);

                return [
                    'label' => $asset->name,
                    'detail' => implode(' · ', array_filter([
                        $asset->patrimony_number ? 'BMP '.$asset->patrimony_number : null,
                        $asset->qr_code,
                        $asset->serial_number ? 'Série '.$asset->serial_number : null,
                        $asset->status->label(),
                    ])),
                    'url' => route($hasScreen ? 'assets.edit' : 'assets.sheet', $asset),
                    'newTab' => ! $hasScreen,
                ];
            })->all();
    }

    private function custodyLogs(string $like): array
    {
        return CustodyLog::query()
            ->with('user')
            ->whereLike('cautela_number', $like)
            ->orderByDesc('checkout_date')
            ->orderByDesc('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (CustodyLog $log) => [
                'label' => 'Cautela '.$log->cautela_number,
                'detail' => implode(' · ', array_filter([$log->user?->name, $log->status])),
                'url' => route('custody.show', $log),
                'newTab' => false,
            ])->all();
    }

    private function users(string $like): array
    {
        return User::query()
            ->whereLike('name', $like)
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::PER_GROUP)
            ->get()
            ->map(fn (User $found) => [
                'label' => trim($found->rank.' '.$found->name),
                'detail' => implode(' · ', array_filter([$found->military_id, $found->is_active ? null : 'Desativado'])),
                'url' => route('admin.users.show', $found),
                'newTab' => false,
            ])->all();
    }
}
