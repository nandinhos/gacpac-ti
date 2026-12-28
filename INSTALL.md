---
title: INSTALL
type: note
permalink: gacpac-ti/install
---

# Instalação — SGTI-GAC

Guia de instalação local com **Laravel Sail** (Docker). Tempo estimado: 15–30 min na primeira vez (build das imagens).

## Pré-requisitos

- Docker + Docker Compose
- Git
- 4 GB de RAM livre (Sail + PostgreSQL + build Vite)

> Não é preciso instalar PHP, Composer, Node ou PostgreSQL no host — tudo roda nos containers.

## Passo a passo

### 1. Clonar e entrar no projeto

```bash
git clone <url-do-repo> gacpac-ti
cd gacpac-ti
```

### 2. Arquivo de ambiente

```bash
cp .env.example .env
```

O `.env.example` já vem ajustado para Sail: `APP_PORT=8900`, banco `pgsql` no host `pgsql`, `APP_NAME=SGTI-GAC`.

### 3. Subir os containers

```bash
docker compose up -d --build
```

Serviços: `laravel.test` (PHP 8.4 + Nginx) e `pgsql` (PostgreSQL).

### 4. Chave, banco e primeiro administrador

```bash
docker compose exec laravel.test php artisan key:generate
# crie também a CUSTODY_SEAL_KEY: veja "Chave do selo das devoluções"
docker compose exec laravel.test php artisan migrate --seed
docker compose exec laravel.test php artisan storage:link
docker compose exec laravel.test php artisan app:criar-admin
```

O `--seed` cria apenas os papéis (`admin`, `operator`, `auditor`, `viewer`) e as permissões: o banco nasce sem usuários e sem dados fictícios.

O `app:criar-admin` pede nome, e-mail (em minúsculas) e senha (não aparece na tela; mínimo de 8 caracteres) e cria o usuário ativo com o papel `admin`. Não existe senha padrão nem tela de cadastro público: os demais usuários são criados pelo administrador em `/admin/users`.

#### Usuários de teste (opcional)

Só para desenvolvimento e homologação. Defina as duas senhas no `.env` (não as grave no repositório):

```env
TESTE_SUPERADMIN_SENHA=
TESTE_USUARIO_SENHA=
```

```bash
docker compose exec laravel.test php artisan config:clear
docker compose exec laravel.test php artisan db:seed --class=UsuariosDeTesteSeeder
```

| E-mail | Papel | Senha |
|---|---|---|
| `superadmin@gacpac.test` | `admin` | valor de `TESTE_SUPERADMIN_SENHA` |
| `usuario@gacpac.test` | `operator` | valor de `TESTE_USUARIO_SENHA` |

Rodar de novo não duplica: atualiza os dois usuários com as senhas atuais. O seeder se recusa a rodar com `APP_ENV=production` ou sem as senhas definidas.

### 5. Assets do frontend

```bash
docker compose exec laravel.test npm install   # só na primeira vez
docker compose exec laravel.test npm run build # gera public/build
```

Para desenvolvimento com hot-reload, use `npm run dev` em vez de `build` (o Vite dev server roda dentro do container).

### 6. Acessar e verificar

- App: http://localhost:8900/login
- Health check: http://localhost:8900/up (esperado: `200`)
- Testes: `docker compose exec laravel.test php artisan test` (esperado: 0 falhas)

## Ferramentas de IA (MCP — opcional, padronizado)

O arquivo vivo `.mcp.json` é **ignorado no Git** (pode conter chaves pessoais). Para ficar no padrão da equipe:

```bash
cp .mcp.json.example .mcp.json
# defina CONTEXT7_API_KEY no ambiente do seu usuário (ex.: ~/.zshrc); o arquivo só lê a variável
# reinicie o agente/IDE para carregar os servidores
```

Servidores padrão: `laravel-boost` (via Sail), `context7` (docs oficiais), `basic-memory` (memória entre sessões), `context-mode` (economia de contexto e sandbox). Nunca commite chaves reais — o template versionado só aponta para a variável de ambiente.

## Câmera para ler etiquetas (exige HTTPS)

O navegador só libera a câmera em endereço seguro. No próprio computador do sistema, `http://localhost:8900` basta. De qualquer outro aparelho (celular ou outro computador), o acesso precisa ser por **HTTPS**; por `http://` a leitura mostra a causa na tela e resta digitar o código.

- Publique o sistema atrás de um servidor web ou proxy com HTTPS e ajuste `APP_URL` para o endereço `https://`.
- O sistema ainda não confia em cabeçalhos de proxy (`X-Forwarded-Proto`). Um proxy que só repassa a requisição por `http` faz as telas saírem com endereços `http://`, que o navegador bloqueia (tela sem estilo, botões sem resposta). Ou o servidor entrega a requisição ao PHP já marcada como HTTPS, ou a configuração de proxies confiáveis do Laravel precisa ser feita antes.
- Com certificado próprio (rede sem domínio público), instale o certificado da autoridade em cada aparelho e marque-o como confiável. Só aceitar o aviso do navegador não basta no iPhone: instale o perfil e ative a confiança em Ajustes → Geral → Sobre → Ajustes de Confiança de Certificado.
- Sem HTTPS, "Ler de uma imagem" (foto da etiqueta) e a digitação continuam funcionando.

## Atualizar uma instalação existente

Algumas migrations do ciclo 3 não têm volta: faça a cópia do banco antes.

```bash
docker compose exec -T pgsql sh -c 'pg_dump -U "$POSTGRES_USER" -Fc "$POSTGRES_DB"' > ~/gacpac-antes.dump
git pull
docker compose up -d --build
docker compose exec laravel.test composer install
docker compose exec laravel.test npm install
docker compose exec laravel.test npm run build
docker compose exec laravel.test php artisan migrate --seed   # devolve as permissões dos papéis ao padrão
# crie a CUSTODY_SEAL_KEY, se ainda não existir: veja "Chave do selo das devoluções"
docker compose restart laravel.test
```

A cópia contém dados reais: guarde fora do repositório. O `pg_dump` leva só o banco. A cópia completa tem três partes: o banco, os arquivos de `storage/app/private` (fotos, termos e comprovantes assinados) e a `CUSTODY_SEAL_KEY`.

## Chave do selo das devoluções

Sem `CUSTODY_SEAL_KEY` no `.env`, o sistema recusa registrar devolução e carregar os dados de exemplo. Crie uma vez, na instalação ou ao atualizar:

```bash
grep -q '^CUSTODY_SEAL_KEY=.' .env || { sed -i '/^CUSTODY_SEAL_KEY=$/d' .env; printf '\nCUSTODY_SEAL_KEY=%s\n' "$(openssl rand -hex 32)" >> .env; }
```

- **Não troque nem perca:** com outra chave, os selos antigos aparecem como "Selado com outra chave" e não podem mais ser conferidos.
- **Guarde uma cópia em lugar seguro, fora do banco:** a cópia do `pg_dump` não leva a chave.
- **Ao levar o banco para outra máquina,** leve também esta chave.

## Servidor de e-mail

O sistema envia e-mail só para "esqueci a senha". Com `MAIL_MAILER=log` (padrão), nada é enviado: a mensagem vai para `storage/logs/laravel.log`. Para enviar de verdade, preencha no `.env`:

```env
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=endereço-do-servidor
MAIL_PORT=587
MAIL_USERNAME=conta-de-envio
MAIL_PASSWORD="senha-da-conta"
MAIL_FROM_ADDRESS=conta-de-envio@dominio
```

- **Porta:** 465 usa SSL; 587 e 25 usam STARTTLS quando o servidor oferece. `MAIL_SCHEME` pode ficar em `null`.
- **Servidor sem autenticação:** deixe `MAIL_USERNAME` e `MAIL_PASSWORD` em `null`.
- **Teste:** rode `docker compose exec laravel.test php artisan config:clear` e peça uma nova senha pela tela, com um usuário que tenha e-mail real. A tela responde sempre a mesma coisa; se o e-mail não chegar, o erro está em `storage/logs/laravel.log`.

## Renovar os segredos locais

Cada máquina tem a sua `APP_KEY` e a sua senha de banco. Nenhuma das duas vai para o Git. A `CUSTODY_SEAL_KEY` não se renova.

- **`APP_KEY`:** `docker compose exec laravel.test php artisan key:generate --force` e reinicie o `laravel.test`. As sessões abertas caem. Dados criptografados com a chave antiga deixam de abrir; hoje o sistema não grava nenhum.
- **Senha do banco:** troque primeiro no PostgreSQL (`docker compose exec pgsql sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'` e, no prompt, `\password`), depois em `DB_PASSWORD` no `.env`, e rode `docker compose up -d`. Mudar só o `.env` derruba a conexão, porque a senha fica gravada no volume.

## Comandos do dia a dia

```bash
docker compose up -d                    # subir
docker compose down                     # parar
docker compose exec laravel.test php artisan migrate          # novas migrations
docker compose exec laravel.test php artisan test --filter=X  # um teste
docker compose logs -f laravel.test     # logs da app
```

## Problemas comuns

| Sintoma | Causa provável | Solução |
|---|---|---|
| `502` no navegador | Container ainda subindo ou build incompleto | `docker compose up -d --build` e aguarde o health do `pgsql` |
| `500` no login | `APP_KEY` ausente | `php artisan key:generate` dentro do container |
| Página sem CSS | `public/build` ausente | `npm run build` dentro do container |
| Fotos não aparecem | symlink do storage | `php artisan storage:link` dentro do container |
| Porta ocupada | outro serviço na 8900 | ajuste `APP_PORT` no `.env` e recrie (`up -d`) |
| `vendor/autoload.php` ausente ou classe Illuminate não encontrada | vendor dessincronizado | `docker compose exec laravel.test composer install` e rode os testes de novo |

## Premissas deste guia

- Instalação **local de desenvolvimento** com Sail; produção exige HTTPS, segredos próprios e `APP_DEBUG=false`.
- Banco padrão é o PostgreSQL do compose; trocar de SGBD exige ajustar `.env` e drivers.
