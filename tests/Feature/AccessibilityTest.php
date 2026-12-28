<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** A marcação; o comportamento com teclado é provado em tests/visual/teclado.mjs */
class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function every_layout_starts_with_the_skip_link_and_has_live_regions(): void
    {
        $paginas = [
            $this->get(route('login')),
            $this->actingAs($this->adminUser())->get(route('dashboard')),
        ];

        foreach ($paginas as $pagina) {
            $pagina->assertOk()
                ->assertSeeInOrder(['<body', 'href="#conteudo"', 'Pular para o conteúdo', 'id="conteudo" tabindex="-1"'], false)
                ->assertSee('aria-live="polite"', false)
                ->assertSee('aria-live="assertive"', false);
        }
    }

    #[Test]
    public function screens_do_not_take_the_focus_away_from_the_skip_link(): void
    {
        $this->actingAs($this->adminUser());

        foreach (['sectors.create', 'categories.create', 'assets.create', 'profile.edit'] as $rota) {
            $this->get(route($rota))->assertOk()->assertDontSee('autofocus', false);
        }
    }

    #[Test]
    public function modals_are_named_dialogs_that_trap_the_focus(): void
    {
        $this->blade('<x-modal name="envio" title="Enviar arquivo">Corpo</x-modal>')
            ->assertSee('role="dialog"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="envio-title"', false)
            ->assertSee('id="envio-title"', false)
            ->assertSee('x-trap.noscroll="show"', false)
            ->assertSee('keydown.escape.window', false);

        $this->blade('<x-confirm-modal id="apagar" title="Apagar" message="Certeza?" />')
            ->assertSee('role="dialog"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="apagar-title"', false)
            ->assertSee('aria-describedby="apagar-message"', false)
            ->assertSee('id="apagar-message"', false)
            ->assertSee('x-trap.noscroll="open"', false)
            ->assertSee('keydown.escape.window', false);
    }

    #[Test]
    public function field_errors_carry_the_name_of_their_field(): void
    {
        $erros = (new ViewErrorBag)->put('default', new MessageBag([
            'name' => ['Informe o nome.'],
            'fotos.0' => ['Arquivo inválido.'],
        ]));
        view()->share('errors', $erros);

        $this->blade('<x-input-error :messages="$errors->get(\'name\')" />')
            ->assertSee('data-erro="name"', false);

        $this->blade('<x-input-error :messages="collect($errors->get(\'fotos.*\'))->flatten()->all()" />')
            ->assertSee('data-erro="fotos"', false);
    }

    #[Test]
    public function errors_of_a_named_bag_also_carry_the_name_of_their_field(): void
    {
        $this->actingAs($this->adminUser())
            ->from(route('profile.edit'))
            ->put(route('password.update'), [
                'current_password' => 'errada',
                'password' => 'nova-senha-123',
                'password_confirmation' => 'outra-senha-123',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrorsIn('updatePassword', ['current_password', 'password']);

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('data-erro="current_password"', false)
            ->assertSee('data-erro="password"', false);
    }

    #[Test]
    public function alerts_are_marked_to_be_announced(): void
    {
        foreach (['success', 'error'] as $tipo) {
            $this->blade('<x-ui.alert type="'.$tipo.'">Pronto</x-ui.alert>')
                ->assertSee('data-aviso="'.$tipo.'"', false)
                ->assertSee('aria-live="off"', false);
        }

        // Os demais são texto fixo da tela: quem fala é o próprio papel do aviso
        $this->blade('<x-ui.alert type="warning">Atenção</x-ui.alert>')
            ->assertSee('role="alert"', false)
            ->assertDontSee('data-aviso', false);
    }

    #[Test]
    public function menus_are_named_and_mark_the_current_item(): void
    {
        $html = $this->actingAs($this->adminUser())->get(route('sectors.index'))->assertOk()->getContent();

        $this->assertSame(2, substr_count($html, '<nav aria-label="Menu principal"'));
        $this->assertStringContainsString('<nav aria-label="Menu do usuário"', $html);
        // Menu fixo e menu do celular: só o item Setores, nos dois
        $this->assertSame(2, substr_count($html, 'aria-current="page"'));
        preg_match_all('/href="([^"]+)"\s+aria-current="page"/', $html, $atuais);
        $this->assertSame([route('sectors.index'), route('sectors.index')], $atuais[1]);
    }

    #[Test]
    public function the_user_menu_marks_the_profile_as_the_current_item(): void
    {
        $this->actingAs($this->adminUser());
        $perfilAtual = '/<nav aria-label="Menu do usuário">\s*<a [^>]*href="'.preg_quote(route('profile.edit'), '/').'"[^>]*aria-current="page"/';

        $this->assertMatchesRegularExpression($perfilAtual, $this->get(route('profile.edit'))->assertOk()->getContent());
        $this->assertDoesNotMatchRegularExpression($perfilAtual, $this->get(route('dashboard'))->assertOk()->getContent());
    }

    #[Test]
    public function icon_only_buttons_of_the_photo_viewer_have_a_name(): void
    {
        $this->blade('<x-photo-lightbox :photos="collect()" />')
            ->assertSee('aria-label="Fechar"', false)
            ->assertSee('aria-label="Foto anterior"', false)
            ->assertSee('aria-label="Próxima foto"', false);
    }

    #[Test]
    public function focus_stays_visible_even_where_the_outline_was_removed(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/:focus-visible \{\s*outline: 2px solid [^;]+ !important;/', $css);
        $this->assertStringContainsString('.foco-claro :focus-visible', $css);
    }
}
