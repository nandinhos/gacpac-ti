<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });
    }

    public function test_forgot_password_does_not_reveal_who_has_an_account(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // A segunda tentativa do mesmo usuário cai no intervalo mínimo entre pedidos.
        foreach ([$user->email, $user->email, 'ninguem@exemplo.invalid'] as $email) {
            $this->from('/forgot-password')->post('/forgot-password', ['email' => $email])
                ->assertRedirect('/forgot-password')
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', 'Se este e-mail estiver cadastrado, você receberá o link de redefinição de senha.');
        }

        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertCount(1);
    }

    public function test_forgot_password_is_limited_by_address_with_the_same_answer_for_everyone(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $ask = fn (string $email, string $ip) => $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->from('/forgot-password')->post('/forgot-password', ['email' => $email])->assertRedirect('/forgot-password');

        foreach (range(1, 6) as $i) {
            $ask("pessoa{$i}@exemplo.invalid", '10.0.0.1')->assertSessionHasNoErrors();
        }

        foreach ([$user->email, 'ninguem@exemplo.invalid'] as $email) {
            $ask($email, '10.0.0.1')->assertSessionHasErrors('email');
            $this->assertStringContainsString('Muitos pedidos', session('errors')->first('email'));
        }
        Notification::assertNothingSent();

        $ask($user->email, '10.0.0.2')->assertSessionHasNoErrors();
        Notification::assertCount(1);

        $this->travel(61)->seconds();
        $ask('outra@exemplo.invalid', '10.0.0.1')->assertSessionHasNoErrors();
    }

    public function test_mail_failure_does_not_reveal_who_has_an_account(): void
    {
        Password::partialMock()->shouldReceive('sendResetLink')->once()->andThrow(new \RuntimeException('servidor de e-mail fora do ar'));

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'alguem@exemplo.invalid'])
            ->assertRedirect('/forgot-password')
            ->assertSessionHas('status', __('passwords.sent'));
    }

    public function test_reset_with_invalid_link_does_not_reveal_who_has_an_account(): void
    {
        $user = User::factory()->create();

        $errors = array_map(function (string $email) {
            $this->post('/reset-password', [
                'token' => 'invalido',
                'email' => $email,
                'password' => 'uma-senha-longa-1',
                'password_confirmation' => 'uma-senha-longa-1',
            ])->assertSessionHasErrors('email');

            return session('errors')->first('email');
        }, [$user->email, 'ninguem@exemplo.invalid']);

        $this->assertSame($errors[0], $errors[1]);
    }

    public function test_reset_email_is_in_portuguese(): void
    {
        $mail = (new ResetPassword('token-de-teste'))->toMail(User::factory()->make());
        $html = (string) $mail->render();

        $this->assertSame('Redefinição de senha', $mail->subject);
        foreach (['Olá!', 'Redefinir senha', 'Este link vale por 60 minutos.', 'Atenciosamente,', 'Todos os direitos reservados.'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        foreach (['Hello', 'You are receiving', 'will expire', 'If you', 'Regards', 'web browser', 'All rights'] as $text) {
            $this->assertStringNotContainsString($text, $html);
        }
    }
}
