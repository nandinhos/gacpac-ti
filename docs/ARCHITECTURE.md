---
title: ARCHITECTURE
type: note
permalink: gacpac-ti/docs/architecture
---

# Arquitetura — SGTI-GAC

> Estado observado do código na branch `main`. Convenção: nada aqui é adivinhação — cada afirmação vem de arquivo, rota ou teste executado.

## Visão geral

Monolito Laravel 13 com duas superfícies sobre o mesmo domínio:

```
Navegador ──► Blade + Livewire 4 ──► Services ──► Eloquent ──► PostgreSQL
Cliente API ─► Sanctum + Spatie ──► Controllers/API Resources ──┘
```

- **Web (`routes/web.php`):** páginas Livewire por módulo (`app/Livewire/{Assets,Custody,Inventory,Maintenance,Sectors,Categories,Reports,Photos,Notifications,Admin}`), layout `sgaiti`, telas públicas em `layouts/guest`, impressão em `layouts/print`.
- **API (`routes/api.php`, 52 rotas, prefixo `api.`):** controllers em `app/Http/Controllers` com API Resources, auth por token Sanctum (`POST /api/login`), throttle `60 req/min`.
- **Regra de negócio:** camada `app/Services`. Cautela (`CustodyService`), inventário (`InventoryService`: criar, concluir, reabrir) e registro de manutenção (`MaintenanceService`) são compartilhados entre tela e API; os demais componentes Livewire operam direto sobre os Models. Regra nova deve nascer em Services (ver [METODOLOGIA](./METODOLOGIA.md)).
- **Validação:** `app/Http/Requests` (Store/Update por recurso); login web com throttle anti-brute-force.
- **Autorização:** papéis Spatie no guard `web` (`admin` com todas as permissões, `operator`, `auditor`, `viewer`) + Policies/Gates; a API autoriza por policy ou permissão em cada ação (as rotas de notificação atuam só sobre as do próprio usuário).
- **Uploads:** fotos de ativos e termos assinados no disco privado (`local`), entregues por `PrivateFileController` após autorização.
- **Auditoria:** todo modelo usa `Auditable` e tem nome em `AuditLog::MODELS` (`AuditCoverageTest` cobra os dois). Só os eventos do modelo geram registro: nada de `insert`, `update` ou `delete` direto na consulta. O que vive em tabela de ligação é registrado à mão com `auditList()`: itens da cautela, papéis do usuário (`User::changeRoles()`) e comissão do inventário.
- **Exclusão:** sempre lógica (`SoftDeletes`) ou inexistente (`NeverDeleted`, ou `delete()` que recusa); `SoftDeleteTest` cobra de todo modelo. Os vínculos do registro excluído ficam: itens da cautela, conferência e reaberturas do inventário. O arquivo da foto excluída continua no disco. Número de cautela e de comissão excluídas não é reutilizado. Só `demo:clear` (dados de exemplo) e a revogação de token de acesso apagam linhas de verdade. Não há tela para restaurar.
- **Descarga do ativo:** ativo não se exclui. `AssetDischargeService` é o único caminho para fora da carga (`assets.delete`): exige motivo (`DischargeReason`), justificativa e documento, recusa ativo em cautela aberta, cobra a conferência das peças do ativo modificado e grava `asset_discharges` (só se acrescenta, com SHA-256 do documento) junto com o status `BAIXADO`. No motivo `CADASTRO_INDEVIDO`, o BMP e o número de série ficam livres para o cadastro certo, com um `AssetCorrection` que guarda os antigos. `AssetService` recusa esse status por qualquer outro caminho, e a volta dele. O ativo descarregado some do que é carga (`Asset::inCharge()`: lista padrão, painel, relatório, pendentes do inventário, avisos de manutenção) e continua nas cautelas e inventários antigos: no concluído, o não encontrado que foi descarregado depois segue pendente (`InventoryRecord::pendingAssets()`).
- **Design system:** componentes Blade `x-ui:*` em `resources/views/components/ui` (card, table, badge, alert, icon-button, page-header…), além dos componentes de formulário e do `x-confirm-modal` em `resources/views/components`.

## Fluxos principais

### 1. Login web
`GET /login` (guest) → `POST /login` com e-mail e senha, só para conta ativa → sessão → painel. Após 5 falhas o acesso é bloqueado temporariamente.

### 2. Cautela (empréstimo)
Tela `Custody/*` ou `POST /api/custody` → `CustodyService` trava os ativos, cria `CustodyLog`, vincula os ativos ao responsável (`EM_USO`). Na cautela aberta, um item pode ser devolvido ou incluído pela tela, com justificativa; data, autor e motivo ficam em `custody_assets` e o item devolvido sai da relação do militar (tela, lista e termo) e passa para a de já devolvidos. Devolver o último baixa a cautela. Baixa pela tela ou por `PUT /api/custody/{id}/checkin`, que libera os ativos restantes. Toda devolução passa por `CustodyService::giveBack`, que grava em `custody_returns` o texto do que aconteceu e o HMAC-SHA256 dele (`CUSTODY_SEAL_KEY`); `CustodyReturn::status()` confere o selo e o compara com o banco. O papel assinado (termo e comprovante) fica em `custody_documents`, com SHA-256, e trocar ou remover não apaga o arquivo; `signed_term_url` aponta para o termo atual. Cautela com devolução, baixa ou papel assinado não é excluída (`CustodyLog::hasHistory()`). Quem ainda está com o quê: `CustodyLog::heldAssets()` e `Asset::openCustodies()`.

### 3. Inventário
`InventoryRecord` criado (tela ou API) com responsável e, se for o caso, comissão → na tela, conferência por QR/número de série e registro de itens não catalogados → conclusão ou reabertura com justificativa e histórico (`InventoryService`). Concluído não é alterado nem excluído.

### 4. API autenticada
`POST /api/login` (`military_id` + senha, 6 req/min) → token Sanctum → `Authorization: Bearer` nas demais rotas. `GET /api/me` valida; `POST /api/logout` revoga.

## Modelo de dados (núcleo)

`sectors` → `users` (militares, posto/graduação, `sector_id`) · `categories` → `assets` (`category_id`, relação `assetCategory`; a coluna de texto `category` acompanha) (QR, status) → `asset_photos`, `maintenance_records` · `custody_logs` (responsável + retirada/devolução) ↔ `assets` via `custody_assets` · `inventory_records` + `inventory_assets`, `uncatalogued_items`, `reopen_history`.

## Onde mexer

| Quero… | Mexo em… |
|---|---|
| Nova tela | `app/Livewire/<Modulo>/` + `resources/views/livewire/<modulo>/` + rota em `web.php` |
| Novo endpoint | Controller + `FormRequest` + rota em `api.php` (+ teste em `tests/Feature`) |
| Nova regra de negócio | `app/Services` (nunca no controller/Livewire direto) |
| Novo papel/permissão | `RolesAndPermissionsSeeder` + Policy |
| Novo componente visual | `resources/views/components/ui/` |

## Premissas e lacunas

- **Premissa:** PostgreSQL via Sail é o banco suportado; SQLite/MySQL não são testados pela suíte.
- **Lacuna:** não há cache/queue configurados (tudo síncrono) — ponto de evolução se o volume crescer.