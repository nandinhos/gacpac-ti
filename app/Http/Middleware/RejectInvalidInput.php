<?php

namespace App\Http\Middleware;

use App\Support\InputRules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Entrada que o banco não consegue receber para aqui: 404 no caminho, 422 no corpo e na API,
 * e parâmetro ignorado na URL das telas.
 */
class RejectInvalidInput
{
    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->route()?->parameters() ?? [] as $value) {
            abort_if(is_string($value) && ! InputRules::isText($value), 404);
        }

        if ($request->isMethod('GET') && ! $request->is('api/*')) {
            $this->dropInvalidQuery($request);

            return $next($request);
        }

        foreach (Arr::dot($request->all()) as $field => $value) {
            if (is_string($value) && ! InputRules::isText($value)) {
                throw ValidationException::withMessages([$field => "O campo {$field} contém caracteres inválidos."]);
            }
        }

        return $next($request);
    }

    private function dropInvalidQuery(Request $request): void
    {
        foreach ($request->query->all() as $key => $value) {
            $invalid = collect(Arr::dot([$value]))
                ->contains(fn ($item) => is_string($item) && ! InputRules::isText($item));

            // Página fora da faixa estoura o deslocamento da consulta
            if ($key === 'page' && $value !== null) {
                $invalid = ! is_string($value) || ! preg_match('/^[1-9][0-9]{0,8}$/', $value);
            }

            if ($invalid) {
                $request->query->remove($key);
            }
        }
    }
}
