---
permalink: gacpac-ti/docs/atualizacao-laravel-13
title: ATUALIZACAO_LARAVEL_13
type: note
---

# Atualização para o Laravel 13

Motivo: o Laravel 12 deixa de receber correções de segurança em 24/02/2027.
Guia seguido: https://laravel.com/docs/13.x/upgrade

## Dependências

| Pacote | De | Para |
|---|---|---|
| `laravel/framework` | 12.77 | 13.48 |
| `laravel/tinker` | 2.11 | 3.2 |
| `phpunit/phpunit` | 11.5 | 12.5 |

Atualização feita com `composer update ... -W --minimal-changes --no-scripts`, seguida de
`php artisan package:discover`.

Os demais pacotes diretos não mudaram de versão. As únicas outras mudanças de major no
`composer.lock` são dependências do próprio PHPUnit 12, que as exige: `phpunit/php-*`,
`sebastian/*` e `theseer/tokenizer`. Guzzle 8 e Symfony 8 são aceitos pelo Laravel 13,
mas não exigidos, e por isso ficaram de fora.

## Ajustes no projeto

- **CSRF:** `config/sanctum.php` usa `PreventRequestForgery`, novo nome do middleware.
- **Cache:** `serializable_classes` é `false` em `config/cache.php`, então o cache não
  reconstrói objetos. `SectorController@index` passou a guardar arrays, com chave nova
  (`sectors_list_v2`) para não ler o objeto gravado pela versão anterior. A resposta JSON
  não mudou. Quem for guardar dado em cache deve guardar array ou escalar.
- **Sessão:** `serialization` fica em `php`; mudar para `json` derrubaria as sessões abertas.
- **Prefixos e cookie:** `config/cache.php`, `config/database.php` e `config/session.php`
  já definiam os valores, que continuam os mesmos.

## Na implantação

Rodar `composer install` e reiniciar os processos PHP (servidor e filas).
