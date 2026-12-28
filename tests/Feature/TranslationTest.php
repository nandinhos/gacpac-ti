<?php

namespace Tests\Feature;

use App\Livewire\Assets\Index;
use App\Models\Asset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_footer_is_in_portuguese(): void
    {
        Asset::factory()->count(16)->create();
        $this->actingAs($this->adminUser());

        Livewire::test(Index::class)
            ->assertSeeInOrder(['Mostrando', '1', 'a', '15', 'de', '16', 'registros'])
            ->assertSeeHtml('aria-label="Próxima »"')
            ->assertSeeHtml('aria-label="Ir para a página 2"')
            ->assertDontSee('Showing')->assertDontSee('results')->assertDontSee('Go to page');
    }

    public function test_error_pages_are_in_portuguese(): void
    {
        $this->get('/pagina-que-nao-existe')->assertNotFound()->assertSee('Página não encontrada')->assertDontSee('Not Found');

        foreach (['Unauthorized', 'Payment Required', 'Forbidden', 'Page Expired', 'Too Many Requests', 'Server Error', 'Service Unavailable'] as $text) {
            $this->assertNotSame($text, __($text));
        }
    }
}
