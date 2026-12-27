<?php

namespace Tests\Feature;

use App\Models\Asset;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class UniquePatrimonyMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const INDEX = 'assets_patrimony_number_unique';

    private function migration(): object
    {
        return require database_path('migrations/2026_12_27_000000_add_unique_patrimony_number_to_assets_table.php');
    }

    /** Grava o texto como estava antes: sem passar pelo modelo. */
    private function legacy(?string $patrimony, bool $deleted = false): int
    {
        $id = Asset::factory()->create()->id;
        DB::table('assets')->where('id', $id)->update(['patrimony_number' => $patrimony, 'deleted_at' => $deleted ? now() : null]);

        return $id;
    }

    private function values(): array
    {
        return DB::table('assets')->orderBy('id')->pluck('patrimony_number', 'id')->all();
    }

    public function test_repeated_patrimony_aborts_listing_the_numbers_and_changes_nothing(): void
    {
        $this->migration()->down();
        $first = $this->legacy('100');
        $second = $this->legacy(' 100 ');
        $this->legacy(' 200 ');
        $this->legacy('');
        $before = $this->values();

        try {
            $this->migration()->up();
            $this->fail('a migration passou com BMP repetido');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("BMP 100: ativos {$first}, {$second}", $e->getMessage());
            $this->assertStringNotContainsString('BMP 200', $e->getMessage());
        }

        $this->assertSame($before, $this->values());
        $this->assertFalse(Schema::hasIndex('assets', self::INDEX));
    }

    public function test_without_repetition_it_trims_and_indexes_only_active_filled_numbers(): void
    {
        $this->migration()->down();
        $spaced = $this->legacy(' 100 ');
        $empty = $this->legacy('');
        $blank = $this->legacy('   ');
        $deleted = $this->legacy('100', deleted: true);
        $this->legacy(null);

        $this->migration()->up();

        $values = $this->values();
        $this->assertSame(['100', null, null, '100'], [$values[$spaced], $values[$empty], $values[$blank], $values[$deleted]]);
        $this->assertTrue(Schema::hasIndex('assets', self::INDEX));

        $this->expectException(UniqueConstraintViolationException::class);
        DB::transaction(fn () => $this->legacy('100'));
    }
}
