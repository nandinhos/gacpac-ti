---
title: ROADMAP
type: note
permalink: gacpac-ti/roadmap
---

# ROADMAP — Plano Mestre do Projeto

> **Projeto:** gacpac-ti — Sistema de Gestão de Ativos e Cautelas (SGAITI)
> **Versão:** 4.3.0
> **Última varredura:** 2026-09-18
> **Status atual:** Ciclo 1 concluído · **Ciclo 2 aberto com 1 falha crítica de segurança**

> **Atualização de 2026-12-23:** as 15 fases do ciclo 3 foram entregues na branch `feature/ciclo-3-base`
> (439 testes passando). As seções abaixo são o retrato de 2026-09-18, e suas caixas não foram reconferidas.
>
> Pendências do ciclo 3:
> - [x] Filtros e corpos inválidos na API respondem 500; devem responder 422
>   (`tests/Feature/Api/InvalidInputTest.php`: filtros e corpos inválidos respondem 422; `InvalidInputRoutesTest`: nenhuma rota responde 500)
> - [x] Incluir teste de navegador na verificação automática
>   (cenários em `tests/visual/`; quem os roda é `.loop-enginner/visual/gate2.sh`, local e fora do Git)
> - [x] Manutenção: a tela muda o status do ativo e a API não; o campo `type` é livre na API
>   (`MaintenanceRulesTest`: `screen_and_api_leave_the_asset_in_the_same_state` e `only_the_two_types_are_accepted_on_screen_and_api`)
> - [ ] Em cada máquina, atualizar a instalação e renovar os segredos locais ([INSTALL](INSTALL.md))

> **Ciclo 4 (atualização de 2026-12-30):** as 15 fases foram entregues na branch `feature/ciclo-4`:
> descrição oficial e configuração real, acessibilidade, celular e QR Code. Contrato: `.devorq/state/contracts/ct_20261226_ciclo4.md`.
> Os ajustes achados depois (teclado e foco, formulários, andamento e limpeza) estão na branch
> `feature/ciclo-4-ajustes`. Contrato: `.devorq/state/contracts/ct_20261230_ciclo4_ajustes.md`.
> Backlog do produto: [docs/BACKLOG.md](docs/BACKLOG.md).

Este é o **documento único de planejamento** do projeto. Qualquer plano, backlog ou lista
de pendências vive aqui. Não criar planos paralelos.

---

## Linha de base verificada (2026-09-18)

Medições reais, não declarações:

| Verificação | Comando | Resultado |
|---|---|---|
| Suíte de testes | `sail artisan test` | **151 passed** (462 asserções) |
| Vulnerabilidades | `sail composer audit` | **0 advisories** |
| Estilo | `sail pint --test` | **1 issue** (`AppServiceProvider.php`) |
| Migrations | `sail artisan migrate:status` | **Todas aplicadas**, 0 pendentes |
| Rotas | `sail artisan route:list` | 121 totais · 52 API |
| Árvore Git | `git status` | Limpa · `dev` == `main` |
| Componentes Livewire | — | 35 |
| Services | — | 7 |

---

## CICLO 2 — Pendências abertas

Ordenadas por severidade. **P0 bloqueia release.**

### P0-1 · Falha de autorização na camada web (OWASP A01)

**Estado:** aberto · **Risco:** crítico · **Confirmado por execução, não por leitura**

A API está corretamente protegida. **A interface web não está.** Um usuário com o papel
mais baixo (`viewer`) — e igualmente um usuário **sem papel algum** — executa operações
administrativas completas.

Evidência coletada com teste-sonda (papel `viewer`):

```
[ROTAS WEB]                      [AÇÕES]                    [API — controle]
users.index        => 200        apagar setor     => PERMITIDO    GET  /api/users  => 403
users.create       => 200        apagar categoria => PERMITIDO    POST /api/users  => 403
sectors.create     => 200        apagar usuário   => PERMITIDO    POST /api/assets => 403
assets.create      => 200        criar usuário    => PERMITIDO
custody.create     => 200        criar setor      => PERMITIDO
inventory.create   => 200
```

**Causa raiz:** a autorização foi implementada na camada de controllers (Policies + Spatie),
que atende apenas a API. A camada Livewire — que é a interface real do sistema — nunca foi
ligada a essa camada. **34 dos 35 componentes não têm `authorize()`, `Gate` ou `can:`.**
A única exceção é `Inventory/Show`, que chama `Gate::allows` em três mutadores — cobertura
parcial, não total, por isso ainda aparece como alvo de conserto abaixo.
`AccessControlTest` só exercita `/admin/*` e checagens de _ability_ isoladas, por isso a
suíte fica verde apesar do buraco.

**Agravantes:**
- `App\Models\User` **não implementa `MustVerifyEmail`** (linha 5 comentada). O middleware
  `verified` em `routes/web.php:10` é inócuo — não bloqueia ninguém.
- 9 dos 15 usuários no banco **não têm papel atribuído** e ainda assim têm acesso total.

**Armadilha a evitar:** corrigir só com middleware de rota **não resolve**. O middleware
protege o GET inicial; chamadas Livewire subsequentes (`call('delete')`) atingem o componente
direto. A autorização precisa estar **dentro dos componentes** (`mount()` + cada método
mutador), ou via componente-base / atributo compartilhado.

**Escopo do conserto:** todas as mutações Livewire, não apenas as cinco testadas.
Alvos de maior valor: `Custody/*` (cautelas assinadas), `Inventory/Show` (331 LOC,
`confirmReopen`), `Assets/Edit`.

- [ ] Ligar Livewire às Policies existentes (`mount` + métodos mutadores)
- [ ] Decidir e aplicar `MustVerifyEmail` ou remover `verified` das rotas (hoje é falso conforto)
- [ ] Atribuir papel a todos os usuários e definir papel padrão na criação

### P0-2 · Teste de regressão de autorização

**Estado:** aberto · **Depende de:** P0-1

Sem isso, a correção não tem trava. O teste-sonda desta varredura serve de base
(preservado fora do repo durante a auditoria).

- [ ] `tests/Feature/AuthorizationTest.php` — matriz papel × componente × ação, asserção de bloqueio
- [ ] Corrigir divergência: `tests/Feature/AccessControlTest.php` declara a classe `NewAccessControlTest`

### P1-1 · Telas de usuário duplicadas — uma delas é o próprio bypass

**Estado:** aberto · **Risco:** alto

Existem dois conjuntos CRUD completos de usuários:

| Rota | Componentes | Proteção |
|---|---|---|
| `/admin/users*` | `App\Livewire\Admin\Users\*` | `can:users.manage` ✅ |
| `/users*` | `App\Livewire\Users\*` | apenas `auth` ❌ |

O caminho desprotegido **anula** o protegido. Remover `App\Livewire\Users\*` elimina parte
da superfície de ataque do P0-1 — por isso vem logo depois.

- [ ] Decidir: remover o conjunto não-admin, ou proteger ambos
- [ ] Atualizar navegação e rotas conforme a decisão

### P1-2 · Código morto

**Estado:** aberto

- [ ] `app/Livewire/Admin/UserManagement.php` — **zero referências** em rotas, views ou código. Remover.
- [x] `app/Livewire/Photos/Index.php` — resolvido em 2026-12-30: era resíduo e foi removido com a sua view; a tela em uso é a aba Fotos de `assets/edit`.

### P2-1 · Camada de Services incompleta

**Estado:** aberto · **Correção de registro:** a FASE 3 do Ciclo 1 declarava isso concluído — **não está**

| Camada | Adesão |
|---|---|
| Controllers de domínio | 7 de 14 usam Service (os 9 de `Auth/` são scaffolding Breeze) |
| **Livewire** | **0 de 35 usam Service** |

3.153 linhas de regra de negócio vivem dentro dos componentes, contra a regra da
[METODOLOGIA](docs/METODOLOGIA.md) ("regra de negócio em `app/Services`, nunca no
controller/Livewire"). Os 7 services existentes cobrem os módulos certos — falta o consumo.

- [ ] Migrar por módulo, começando pelos maiores: `Inventory/Show` (331), `Assets/Edit` (236), `Custody/Show` (162)
- [ ] Controllers restantes: `ReportController`, `DashboardController`, `NotificationController`, `InventoryReportController`

### P2-2 · Higiene de código

**Estado:** aberto

- [ ] `sail pint` em `app/Providers/AppServiceProvider.php` (1 issue: `unary_operator_spaces`)
- [ ] `ReportController.php:40` — TODO **obsoleto**: `App\Models\MaintenanceRecord` existe e funciona. Remover o comentário.
- [ ] `ReportController` — usa `Request` cru e passa `$request->all()` para a view; sem FormRequest e sem Service
- [ ] `resources/views/reports/pdf/assets.blade.php:9` — TODO de exibição de filtros

### P2-3 · Segurança operacional

**Estado:** aberto

- [ ] Trocar senha seed do admin (`admin123`) em qualquer ambiente exposto
- [ ] Contas administrativas duplicadas no banco: `admin@gac.pac.br` e `admin@sgaiti.com` — consolidar

---

## CICLO 2 — Eixo de Documentação

**Objetivo:** ponto único de entrada, para que outro desenvolvedor assuma o projeto sem
depender de conhecimento tácito.

### Diagnóstico

11 documentos de projeto espalhados em dois níveis, sem índice e com sobreposição:

| Local | Arquivos |
|---|---|
| Raiz (7) | `README` · `INSTALL` · `QUICKSTART` · `CONTRIBUTING` · `ROADMAP` · `SLASH_COMMANDS` · `CLAUDE` |
| `docs/` (4) | `API` · `ARCHITECTURE` · `MAPA` · `METODOLOGIA` |
| Solto (1) | `prompts/opencode.md` |
| `.devorq/` (60+) | Skills e regras do orquestrador — **ferramenta, não documentação do projeto** |

Problemas concretos:
- Não existe índice. A ordem de leitura está enterrada no fim da METODOLOGIA.
- `README` / `QUICKSTART` / `INSTALL` se sobrepõem sem fronteira declarada.
- Documentação de ferramental de IA (`SLASH_COMMANDS`, `CLAUDE.md`, `prompts/`) misturada
  com documentação de produto.
- 13 arquivos de `docs/licoes-aprendidas/` foram removidos em `be830446` — conhecimento
  operacional real (erros Docker/Laravel, fixes de permissão) hoje ausente do repositório.

### Estrutura-alvo

```
README.md          entrada única: o que é, stack, quick start, links
CONTRIBUTING.md    convenção GitHub — permanece na raiz
CLAUDE.md          configuração de IA — permanece na raiz
docs/
  INDEX.md         ÍNDICE MESTRE — ponto único, ordem de leitura, mapa
  ARCHITECTURE.md  camadas e fluxos
  API.md           referência REST
  INSTALL.md       setup (vindo da raiz)
  METODOLOGIA.md   processo e Definition of Done
  MAPA.md          grafo de módulos, papéis, ambientes
  ia/              ferramental de IA (SLASH_COMMANDS, QUICKSTART-IA, opencode)
  licoes-aprendidas/  a decidir — ver abaixo
```

- [ ] Criar `docs/INDEX.md` como ponto único de navegação
- [ ] Mover `INSTALL.md` para `docs/`; fundir `QUICKSTART.md` no `README.md`
- [ ] Agrupar ferramental de IA em `docs/ia/` (inclui `prompts/opencode.md`)
- [ ] Corrigir links cruzados após as movimentações
- [ ] **Decisão pendente do responsável:** restaurar as 13 lições aprendidas de `be830446`, ou mantê-las apenas no basic-memory

---

## Pendências de repositório

### Stashes acumulados — NÃO descartar antes de recuperar o `stash@{3}`

| Stash | Conteúdo | Valor |
|---|---|---|
| `stash@{0}` | `GEMINI.md`, `backend/CLAUDE.md`, `backend/GEMINI.md` | descartável |
| `stash@{1}` | `AI_INSTRUCTIONS.md`, `ANTIGRAVITY.md` | descartável |
| `stash@{2}` | `docs/TASKS.md` + 13 lições aprendidas | histórico |
| **`stash@{3}`** | **`.aidev/plans/backlog/README.md` (162 linhas, arquivo nunca versionado)** | **RECUPERAR** |
| `stash@{4}` | `backend/Dockerfile`, `backend/docker/nginx.conf` + 13 lições aprendidas | histórico |

Quatro dos cinco contêm apenas front matter do basic-memory sobre um layout antigo
(`backend/`) que não existe mais — inaplicáveis hoje.

**O `stash@{3}` é a exceção e o motivo de não descartar nada ainda.** Ele guarda um
backlog de produto que **nunca foi rastreado pelo Git** e não existe em nenhum outro lugar
do repositório. Invisível a `git stash show` (arquivos untracked ficam num terceiro pai);
só aparece com `git show stash@{3}^3`. Conteúdo:

| Feature | Prioridade declarada |
|---|---|
| 009 — Melhorias de UX/UI | Alta |
| 010 — Acessibilidade (WCAG 2.1 AA / Lei 13.146/2017) | **Crítica** — obrigatória para órgão público |
| 011 — Responsividade Mobile | Alta |
| 012 — Sistema de QRCode por número de BMP | **Crítica** |

- [ ] Recuperar `stash@{3}` e versionar o backlog como parte da documentação unificada
- [ ] Só então: **autorização explícita** para `git stash drop` dos demais

### Estado do DEVORQ

- [ ] `.devorq/state/handoffs/` contém dois handoffs de **outro projeto** (`devorq`), com
      campos de template não preenchidos. Limpar ou substituir por handoff real deste projeto.

---

## CICLO 1 — Concluído (histórico · 2026-03-30)

> Mantido como registro. Duas declarações foram **corrigidas** pela varredura de 2026-09-18
> e estão marcadas abaixo.

### FASE 0 — Ferramentas de Desenvolvimento
- [x] Laravel Boost instalado e configurado (MCP Server via `.mcp.json`)
- [x] Orquestrador DEVORQ ativo em `.devorq/`
- [x] `boost:update` no `post-update-cmd` do `composer.json`
- [x] Context7 integrado para documentação externa

### FASE 1 — Docker e Infraestrutura
- [x] PHP 8.4 alinhado no Dockerfile e composer.json
- [x] Fix definitivo de permissão NPM no Dockerfile
- [x] Limpeza de duplicatas Nginx/Supervisor no Dockerfile
- [x] Build limpo via Sail validado

### FASE 2 — Limpeza Frontend (React Residual)
- [x] Remoção de `@headlessui/react` e `@vitejs/plugin-react`
- [x] Limpeza do `vite.config.js`
- [x] Build frontend Blade/Livewire validado

### FASE 3 — Código Base e Serviços
- **CORRIGIDO em 2026-09-18:** ~~Camada `app/Services/` implementada para todos os módulos~~
  — 7 services foram criados, mas **0 dos 35 componentes Livewire os consomem**. Ver **P2-1**.
- [x] Correção de rota duplicada `notifications.index`
- [x] Remoção de endpoints de teste inseguros
- [x] Aplicação de Laravel Pint no código novo

### FASE 4 — API REST Completa
- [x] 52 rotas de API ativas e documentadas
- [x] API Resources para todos os modelos
- [x] Autorização Spatie (Policy-based) **nos controllers da API** — verificado: 403 correto para papel sem permissão
- [x] Rate Limiter `api` configurado (60 req/min)
- [x] Validado com `ApiIntegrationTest`

### FASE 5 — Consolidação da Documentação
- [x] Estrutura inicial em `/docs` (`ARCHITECTURE.md`, `API.md`)
- [x] `CONTRIBUTING.md` com guia de Sail e Git
- [x] `README.md` e `INSTALL.md` reescritos para a stack real
- **CORRIGIDO em 2026-09-18:** consolidação **parcial** — sem índice único e com sobreposição
  entre `README` / `QUICKSTART` / `INSTALL`. Ver **Eixo de Documentação**.

### FASE 6 — Ecossistema de IA
- [x] Laravel Boost (MCP) integrado e validado via Sail
- [x] Serena MCP removida da esteira em 2026-09-16
- [x] MCP declarados em `.mcp.json` (Boost, Context7, Basic Memory, context-mode)
- [x] Grafo AST local via Graphify (`graphify-out/`, ignorado no Git)

---

## Quadro de saúde (revisado em 2026-09-18)

| Módulo | Status | Observação |
|---|---|---|
| Infra | OK | Docker otimizado, build validado |
| **Segurança — API** | OK | Spatie + Sanctum + Throttle, 403 verificado |
| **Segurança — Web** | **FALHA** | **Sem autorização em 34 de 35 componentes. Ver P0-1.** |
| Código | Parcial | Services criados, não consumidos pelo Livewire |
| API | OK | RESTful completa, 52 rotas |
| Testes | OK | 151 verdes — mas cegos à falha de autorização web |
| Docs | Parcial | 11 arquivos sem índice único |
| IA/MCP | OK | Boost + Context7 + Basic Memory + context-mode |

---

## Ordem de execução recomendada

```
STASH recuperar stash@{3}       ← primeiro: conteúdo em risco de perda
P0-1  autorização Livewire      ← bloqueia qualquer release
P0-2  teste de regressão        ← trava a correção
P1-1  remover /users duplicado  ← reduz superfície
P1-2  remover código morto
P2-1  migrar Livewire p/ Services
P2-2  higiene (Pint, TODOs)
P2-3  segurança operacional
DOC   unificação documental     ← pode correr em paralelo
```

Após a recuperação do backlog, as features 009–012 entram na priorização do Ciclo 3 —
010 (acessibilidade) tem exigência legal para órgão público e não deve ficar sem data.
