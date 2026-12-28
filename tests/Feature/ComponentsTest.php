<?php

namespace Tests\Feature;

use App\Enums\AssetStatus;
use App\Livewire\Assets\Index as AssetsIndex;
use App\Traits\WithSorting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\View\ViewException;
use Livewire\Component;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ComponentsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function layout_content_column_shrinks_and_fixed_sidebar_starts_at_lg(): void
    {
        $this->actingAs($this->adminUser())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('flex flex-col flex-1 min-w-0', false)
            ->assertSee('hidden lg:flex lg:flex-col lg:fixed', false)
            ->assertSee("'lg:pl-20' : 'lg:pl-64'", false)
            ->assertDontSee('md:pl-', false)
            ->assertDontSee('md:hidden', false);
    }

    #[Test]
    public function components_have_no_indigo_and_focus_uses_fab_blue(): void
    {
        foreach (File::allFiles(resource_path('views/components')) as $file) {
            $this->assertStringNotContainsString('indigo-', $file->getContents(), $file->getFilename());
        }

        $this->blade('<x-text-input /><x-secondary-button>Voltar</x-secondary-button>')
            ->assertSee('focus:ring-fab-blue', false);
    }

    #[Test]
    public function nav_links_announce_the_current_page(): void
    {
        foreach (['nav-link', 'responsive-nav-link'] as $link) {
            $this->blade("<x-{$link} href=\"/destino\" :active=\"true\">Ir</x-{$link}>")->assertSee('aria-current="page"', false);
            $this->blade("<x-{$link} href=\"/destino\">Ir</x-{$link}>")->assertDontSee('aria-current', false);
        }
    }

    #[Test]
    public function buttons_become_links_when_given_href(): void
    {
        foreach (['primary' => 'submit', 'secondary' => 'button', 'danger' => 'submit'] as $kind => $type) {
            $this->blade("<x-{$kind}-button href=\"/destino\">Ir</x-{$kind}-button>")
                ->assertSee('<a href="/destino" class="inline-flex', false)
                ->assertSee('</a>', false)
                ->assertDontSee('<button', false)
                ->assertDontSee('type=', false);

            $this->blade("<x-{$kind}-button>Ir</x-{$kind}-button>")
                ->assertSee('<button type="'.$type.'" class="inline-flex', false)
                ->assertSee('</button>', false);
        }
    }

    #[Test]
    public function action_buttons_are_marked_for_the_loading_guard_and_links_are_not(): void
    {
        foreach (['primary', 'secondary', 'danger'] as $kind) {
            $this->blade("<x-{$kind}-button wire:click=\"salvar\">Ir</x-{$kind}-button>")
                ->assertSee('data-botao="texto"', false)
                // O disabled tiraria o foco do botão que abre um modal.
                ->assertDontSee('wire:loading', false);
            $this->blade("<x-{$kind}-button href=\"/destino\">Ir</x-{$kind}-button>")->assertDontSee('data-botao', false);
        }

        $this->blade('<x-ui.icon-button label="Salvar">S</x-ui.icon-button>')->assertSee('data-botao="icone"', false);
        $this->blade('<x-ui.icon-button label="Ver" href="/destino">V</x-ui.icon-button>')->assertDontSee('data-botao', false);
    }

    #[Test]
    public function action_buttons_call_the_server_through_wire_directives(): void
    {
        // O Livewire só marca data-loading em ação de diretiva wire:; via x-on com $wire a trava não vale.
        $botao = '/<x-(?:primary-button|secondary-button|danger-button|ui\.icon-button)\b(?:[^>"]|"[^"]*"|->)*?(?:x-on:|@)click[\w.]*="[^"]*\$wire\./';

        foreach (File::allFiles(resource_path('views')) as $view) {
            $this->assertDoesNotMatchRegularExpression($botao, $view->getContents(), $view->getRelativePathname());
            // O JavaScript do Livewire servido prefixa $wire. em toda variável: a do Alpine chegaria nula.
            $this->assertDoesNotMatchRegularExpression('/wire:click="\w+\([^"]*(?<![.$\w>-])(?:userId|deletePhotoId|notificationId|captionText)\b/', $view->getContents(), $view->getRelativePathname());
        }
    }

    #[Test]
    public function writing_buttons_do_not_hide_themselves_before_the_server_answers(): void
    {
        // Sumindo no próprio clique, o botão leva junto o aviso de andamento: quem fecha é o servidor.
        $botao = '/<x-(?:primary-button|secondary-button|danger-button|ui\.icon-button)\b(?=(?:[^>"]|"[^"]*"|->)*?wire:click=)(?:[^>"]|"[^"]*"|->)*?x-on:click="[^"]*\b(?:open|editing) = false/';

        foreach (File::allFiles(resource_path('views')) as $view) {
            $this->assertDoesNotMatchRegularExpression($botao, $view->getContents(), $view->getRelativePathname());
        }
    }

    #[Test]
    public function select_textarea_alert_and_page_header_render(): void
    {
        $this->blade('<x-select name="tipo" disabled><option value="1">Um</option></x-select>')
            ->assertSee('<select disabled', false)
            ->assertSee('focus:ring-fab-blue', false)
            ->assertSee('<option value="1">Um</option>', false);

        $this->blade('<x-textarea name="obs">Texto atual</x-textarea>')
            ->assertSee('rows="3"', false)
            ->assertSee('>Texto atual</textarea>', false);

        $this->blade('<x-ui.alert type="error">Falhou</x-ui.alert>')
            ->assertSee('role="alert"', false)
            ->assertSee('bg-red-50', false)
            ->assertSee('Falhou');

        $this->blade('<x-ui.page-header title="Ativos" subtitle="Cadastro"><x-slot name="actions">Novo</x-slot></x-ui.page-header>')
            ->assertSeeInOrder(['Ativos', 'Cadastro', 'Novo']);
    }

    #[Test]
    public function table_has_one_markup_with_column_labels_and_card_actions(): void
    {
        $html = (string) $this->blade(<<<'BLADE'
            <x-ui.table>
                <x-slot name="head"><x-ui.th>Nome</x-ui.th></x-slot>
                <tr>
                    <x-ui.td label="Nome">Notebook</x-ui.td>
                    <x-ui.td actions>Editar</x-ui.td>
                </tr>
            </x-ui.table>
            BLADE);

        $this->assertSame(1, substr_count($html, '<table'));
        $this->assertSame(1, substr_count($html, 'Notebook'));
        $this->assertStringContainsString('class="overflow-x-auto"', $html);
        $this->assertStringContainsString('ui-table', $html);
        $this->assertStringContainsString('data-label="Nome"', $html);
        $this->assertStringContainsString('data-actions', $html);

        $css = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString('max-width: 767.98px', $css);
        $this->assertStringContainsString('content: attr(data-label)', $css);
        $this->assertStringContainsString('td[data-actions]', $css);
    }

    #[Test]
    public function table_dividers_do_not_override_card_borders(): void
    {
        // O seletor de divide-* é mais específico que o do cartão e apagaria a borda da 2ª linha em diante
        $table = File::get(resource_path('views/components/ui/table.blade.php'));

        $this->assertDoesNotMatchRegularExpression('/(?<!md:)\bdivide-/', $table);
        $this->assertStringContainsString('md:divide-y', $table);
        $this->assertStringNotContainsString('divide-', File::get(resource_path('css/app.css')));
    }

    #[Test]
    public function header_cell_and_empty_row_share_horizontal_padding(): void
    {
        foreach ([
            '<x-ui.th>Nome</x-ui.th>',
            '<x-ui.td>Valor</x-ui.td>',
            '<x-ui.empty-row :colspan="3" message="Nada" />',
        ] as $template) {
            $this->blade($template)->assertSee('px-6', false);
        }

        // No cartão a linha é uma coluna flex, então a célula única ocupa a largura toda
        $this->blade('<x-ui.empty-row :colspan="3" message="Nada" />')->assertDontSee('whitespace-nowrap', false);
        $this->assertStringContainsString('flex flex-col', File::get(resource_path('css/app.css')));
    }

    #[Test]
    public function sortable_header_shows_direction_and_toggles(): void
    {
        Livewire::test(SortableStub::class)
            ->assertSeeHtml('aria-sort="ascending"')
            ->assertSeeHtml('wire:click="sortBy(\'name\')"')
            ->assertSee('↑')
            ->call('sortBy', 'name')
            ->assertSet('sortDirection', 'desc')
            ->assertSeeHtml('aria-sort="descending"')
            ->assertSee('↓')
            ->call('sortBy', 'email')
            ->assertSet('sortField', 'email')
            ->assertSet('sortDirection', 'asc');
    }

    #[Test]
    public function sorting_ignores_fields_and_directions_outside_the_allowed_list(): void
    {
        Livewire::withQueryParams(['sortField' => 'password', 'sortDirection' => 'desc'])
            ->test(SortableStub::class)
            ->assertSee('name asc')
            ->call('sortBy', 'password')
            ->assertSee('name asc');

        Livewire::actingAs($this->adminUser())
            ->withQueryParams(['sortField' => 'coluna_inexistente', 'sortDirection' => 'qualquer'])
            ->test(AssetsIndex::class)
            ->assertOk();

        Livewire::withQueryParams(['sortField' => 'email', 'sortDirection' => 'name; drop table users'])
            ->test(SortableStub::class)
            ->assertSee('email asc');
    }

    #[Test]
    public function icon_button_has_40px_target_and_accessible_label(): void
    {
        $this->blade('<x-ui.icon-button label="Excluir ativo" danger wire:click="delete">x</x-ui.icon-button>')
            ->assertSee('<button type="button"', false)
            ->assertSee('wire:click="delete"', false)
            ->assertSee('aria-label="Excluir ativo"', false)
            ->assertSee('title="Excluir ativo"', false)
            ->assertSee('h-10 w-10', false)
            ->assertSee('text-red-600', false);

        $this->blade('<x-ui.icon-button label="Editar" href="/editar">x</x-ui.icon-button>')
            ->assertSee('<a href="/editar"', false)
            ->assertSee('aria-label="Editar"', false)
            ->assertDontSee('<button', false);
    }

    #[Test]
    public function icon_button_without_label_fails(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('x-ui.icon-button exige o atributo label.');

        $this->blade('<x-ui.icon-button>x</x-ui.icon-button>');
    }

    #[Test]
    public function badge_uses_enum_label_and_color_or_named_color_with_text(): void
    {
        foreach (AssetStatus::cases() as $status) {
            $this->blade('<x-ui.badge :status="$status" />', ['status' => $status])
                ->assertSee($status->label())
                ->assertSee($status->color(), false);
        }

        $this->blade('<x-ui.badge color="green">Ativo</x-ui.badge>')
            ->assertSee('bg-green-100 text-green-800', false)
            ->assertSee('Ativo');

        $this->blade('<x-ui.badge color="inexistente">Papel</x-ui.badge>')
            ->assertSee('bg-gray-100 text-gray-800', false);
    }

    #[Test]
    public function header_cell_uses_complete_class_names(): void
    {
        $this->assertStringNotContainsString('text-{{', File::get(resource_path('views/components/ui/th.blade.php')));

        foreach (['left', 'center', 'right'] as $align) {
            $this->blade('<x-ui.th :align="$align">Nome</x-ui.th>', ['align' => $align])
                ->assertSee('text-'.$align, false);
        }
    }

    #[Test]
    public function documentation_lists_every_component(): void
    {
        $docs = File::get(base_path('docs/COMPONENTES.md'));

        foreach (File::allFiles(resource_path('views/components')) as $file) {
            $name = str_replace(['.blade.php', '/'], ['', '.'], $file->getRelativePathname());

            $this->assertMatchesRegularExpression('/<x-'.preg_quote($name, '/').'[\s>\/]/', $docs, "Falta {$name}");
        }
    }
}

class SortableStub extends Component
{
    use WithSorting;

    protected function sortableFields(): array
    {
        return ['name', 'email'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function render(): string
    {
        return <<<'BLADE'
            <div>
                <table><thead><tr><x-ui.th sort="name">Nome</x-ui.th><x-ui.th sort="email">E-mail</x-ui.th></tr></thead></table>
                {{ implode(' ', $this->currentSort()) }}
            </div>
            BLADE;
    }
}
