<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

use function Illuminate\Support\defer;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        // Por endereço e antes do envio: quem passa do limite recebe a mesma resposta, tenha ou não conta.
        $key = 'forgot-password|'.$request->ip();

        if (RateLimiter::hit($key) > 6) {
            throw ValidationException::withMessages([
                'email' => 'Muitos pedidos seguidos. Tente novamente em '.RateLimiter::availableIn($key).' segundos.',
            ]);
        }

        // A tela não revela quem está cadastrado: a resposta é a mesma e sai antes do envio,
        // para que nem a demora nem uma falha do servidor de e-mail mostrem a diferença.
        $credentials = $request->only('email');
        defer(fn () => Password::sendResetLink($credentials));

        return back()->with('status', __(Password::RESET_LINK_SENT));
    }
}
