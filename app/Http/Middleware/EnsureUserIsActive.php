<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Encerra a sessão web de quem foi desativado depois de entrar.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        // Só o false explícito: um model recém-criado pode não ter o atributo carregado
        if ($request->user()?->is_active === false) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Interrompe aqui: o `auth` da rota já rodou antes deste middleware
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
