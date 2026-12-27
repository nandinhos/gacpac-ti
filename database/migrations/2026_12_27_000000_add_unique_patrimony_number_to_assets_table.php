<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * BMP e patrimônio são o mesmo número: dois ativos não excluídos não podem repeti-lo.
 */
return new class extends Migration
{
    private const INDEX = 'assets_patrimony_number_unique';

    public function up(): void
    {
        $rows = DB::table('assets')->whereNotNull('patrimony_number')->orderBy('id')->get(['id', 'patrimony_number', 'deleted_at']);

        $repeated = $rows->whereNull('deleted_at')
            ->groupBy(fn ($row) => Str::trim($row->patrimony_number))
            ->forget('')
            ->filter(fn ($group) => $group->count() > 1);

        if ($repeated->isNotEmpty()) {
            $list = $repeated->map(fn ($group, $bmp) => "BMP {$bmp}: ativos ".$group->pluck('id')->implode(', '))->implode('; ');

            throw new RuntimeException("Há BMP (patrimônio) repetido. Corrija antes de migrar; nada foi alterado. {$list}.");
        }

        foreach ($rows as $row) {
            $value = Str::trim($row->patrimony_number) ?: null;

            if ($value !== $row->patrimony_number) {
                DB::table('assets')->where('id', $row->id)->update(['patrimony_number' => $value]);
            }
        }

        DB::statement('CREATE UNIQUE INDEX '.self::INDEX.' ON assets (patrimony_number) WHERE deleted_at IS NULL AND patrimony_number IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX '.self::INDEX);
    }
};
