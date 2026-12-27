<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Limites de entrada que o banco exige, num só lugar: o que passa daqui o PostgreSQL aceita.
 */
class InputRules
{
    /** Colunas decimal(10,2). */
    public const MONEY = ['bail', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'];

    public const DATE = ['bail', 'date', 'after_or_equal:1900-01-01', 'before_or_equal:2999-12-31'];

    private const ID = ['sometimes', 'bail', 'nullable', 'integer'];

    /**
     * Filtros das listagens da API. Devolve só o que foi enviado e é válido; o resto vira 422.
     *
     * @param  array<string, array<mixed>>  $extra  filtros próprios do recurso
     * @return array<string, mixed>
     */
    public static function listFilters(Request $request, array $extra = []): array
    {
        return $request->validate($extra + [
            'page' => ['sometimes', 'bail', 'nullable', 'integer', 'between:1,1000000000'],
            'per_page' => ['sometimes', 'bail', 'nullable', 'integer', 'between:1,100'],
            'search' => ['sometimes', 'bail', 'nullable', 'string', 'max:255'],
            'sector_id' => self::ID,
            'category_id' => self::ID,
            'user_id' => self::ID,
        ]);
    }

    /**
     * Texto de filtro de tela: o valor da URL pode chegar como número, mas nunca como lista.
     *
     * @return array<mixed>
     */
    public static function filterText(): array
    {
        return ['nullable', function (string $attribute, mixed $value, \Closure $fail) {
            if (! is_scalar($value) || ! self::isText((string) $value) || mb_strlen((string) $value) > 255) {
                $fail('Filtro inválido.');
            }
        }];
    }

    /** O PostgreSQL recusa o byte nulo e texto fora do UTF-8. */
    public static function isText(string $value): bool
    {
        return mb_check_encoding($value, 'UTF-8') && ! str_contains($value, "\0");
    }
}
