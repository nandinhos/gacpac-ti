---
title: API
type: note
permalink: gacpac-ti/docs/api
---

# API REST — SGTI-GAC

> Gerado a partir de `php artisan route:list --path=api` (51 rotas, prefixo de nomes `api.`).

- **Base URL (local):** `http://localhost:8900/api`
- **Autenticação:** token Sanctum via `POST /api/login` → usar `Authorization: Bearer <token>`
- **Login:** `military_id` + `password` (não é o e-mail). Usuário sem `military_id` ou desativado não entra pela API. Cada login revoga os tokens anteriores do usuário.
- **Limite:** 60 req/min (throttle `api`); login: 6 req/min
- **Autorização:** policies e permissões por recurso (papéis Spatie); sem permissão, 403
- **Erros:** validação e regra de negócio respondem 422; registro inexistente ou identificador mal formado (ex.: `/api/assets/abc`) responde 404
- **Buscas:** o parâmetro `search` não diferencia maiúsculas de minúsculas

## O que o ciclo 4 mudou para quem usa a API

- Dados oficiais do ativo não mudam depois de preenchidos (422).
- Manutenção segue a mesma regra da tela; upgrade, anulação e fotos de evidência são só pela tela.
- A configuração de fábrica e a atual são devolvidas, só para leitura, na consulta de um computador.
- `/api/assets/qr/{qrCode}` aceita BMP, código interno ou número de série.
- Entrada inválida responde 404 ou 422, não 500.
- Correção de dado oficial, etiquetas, conferência por câmera e busca global não têm endpoint: são telas.

## Filtros e erros de validação

Filtro de listagem ou campo do corpo inválido responde **422**, mesmo sem o cabeçalho `Accept: application/json`, com o nome de cada campo recusado:

```json
{
  "message": "O campo sector id deve ser um número inteiro.",
  "errors": { "sector_id": ["O campo sector id deve ser um número inteiro."] }
}
```

(o texto da mensagem varia conforme a regra violada; use as chaves de `errors`)

Filtros comuns a todas as listagens (enviado vazio, o filtro é ignorado):

| Filtro | Aceita |
|---|---|
| `per_page` | inteiro de 1 a 100 (padrão 15; notificações, 20). Setores, `users/active`, `users/sector` e `maintenance/upcoming` devolvem a lista inteira |
| `page` | inteiro de 1 a 1000000000 |
| `search` | texto de até 255 caracteres |
| `sector_id`, `category_id`, `user_id` | inteiro |

Filtros próprios:

| Listagem | Filtro | Aceita |
|---|---|---|
| `/api/custody` | `status` | `open`, `closed` |
| `/api/inventory` | `status` | `Em Andamento`, `Concluído`, `Reaberto` |
| `/api/assets/{asset}/maintenance` | `type` | texto de até 255 caracteres (registros antigos podem ter outros tipos) |
| `/api/maintenance/upcoming` | `days` | inteiro de 0 a 3650 (padrão 30) |
| `/api/notifications` | `read` | `true`, `false` |
| `/api/notifications` | `type` | texto de até 255 caracteres |

No corpo: chaves (`*_id`, `userId`, `assetIds`) são inteiros de registros existentes; textos curtos têm até 255 caracteres; `cost` vai de 0 a 99999999.99 com até 2 casas; datas vão de 1900-01-01 a 2999-12-31. Texto com byte nulo ou fora do UTF-8 é recusado.

## Auth

| Método | URI | Nome |
|---|---|---|
| POST | `/api/login` | login (`military_id` + `password` → token) |
| POST | `/api/logout` | `api.` (revoga token) |
| GET | `/api/me` | `api.me` (usuário autenticado) |
| GET | `/api/health` | saúde do serviço |

## Ativos (`AssetController`)

| Método | URI | Nome |
|---|---|---|
| GET | `/api/assets` | `api.assets.index` |
| POST | `/api/assets` | `api.assets.store` |
| GET | `/api/assets/qr/{qrCode}` | `api.assets.by-qr` (BMP, código interno ou série) |
| GET | `/api/assets/{asset}` | `api.assets.show` |
| PUT/PATCH | `/api/assets/{asset}` | `api.assets.update` |
| DELETE | `/api/assets/{asset}` | `api.assets.destroy` |

- Listagem: filtros `search` (nome), `sector_id`, `category_id`, `per_page` (15).
- `/api/assets/qr/{qrCode}`: 404 se nada casar; se o valor servir a mais de um ativo, 422 em `errors.code`, sem escolher.
- `patrimony_number` é o BMP (patrimônio): opcional, aceito na criação e na alteração e devolvido na resposta. É gravado sem espaços nas pontas (vazio vira nulo) e não se repete entre ativos não excluídos (422 em `errors.patrimony_number`, com o ativo que já tem o número). A descarga por cadastro indevido deixa o BMP e o `serial_number` livres para outro ativo.
- `qr_code` (código interno) é opcional na criação: sem ele, o servidor gera o próximo da sequência (`TI-000001`, `TI-000002`, ...) ao salvar, e a resposta o devolve. O número não é reutilizado, mesmo que o ativo seja excluído. A antiga rota `/api/assets/utils/next-qr-code` deixou de existir.
- Criação exige `name`, `category_id`, `sector_id` e `status` (`DISPONIVEL`, `EM_USO`, `MANUTENCAO`, `EXTRAVIADO`). A coluna de texto `category` é preenchida a partir de `category_id`.
- A resposta traz `category` como objeto (a categoria do ativo).
- **Descarga só pela tela**: o ativo sai da carga (`BAIXADO`) com motivo, justificativa e documento. Criar ou alterar com `status` `BAIXADO`, tirar um ativo desse status e `DELETE` respondem 422. A listagem inclui os baixados: use o `status` de cada um.

### Configuração (só leitura)

`GET /api/assets/{asset}` (e `GET /api/assets/qr/{qrCode}`) de um ativo do tipo `COMPUTADOR`, `NOTEBOOK` ou `SERVIDOR` traz também `configuration`, com a configuração de fábrica e a atual por componente (`PROCESSADOR`, `MEMORIA`, `ARMAZENAMENTO`, `VIDEO`, `SISTEMA_OPERACIONAL`). `null` significa não informada. Nos demais tipos e na listagem o campo não vem. A API não registra nem anula configuração: enviar `configuration` na criação ou na alteração não tem efeito.

```json
"configuration": {
  "factory": { "PROCESSADOR": null, "MEMORIA": "8 GB", "ARMAZENAMENTO": null, "VIDEO": null, "SISTEMA_OPERACIONAL": null },
  "current": { "PROCESSADOR": null, "MEMORIA": "16 GB", "ARMAZENAMENTO": null, "VIDEO": null, "SISTEMA_OPERACIONAL": null }
}
```

### Campos imutáveis

`name` (descrição), `patrimony_number` (BMP), `serial_number`, `brand`, `model` e `qr_code` vêm do sistema oficial. Depois de preenchidos não mudam: a tentativa responde 422 no próprio campo. Reenviar o mesmo valor é aceito, e um campo que ficou vazio pode ser preenchido uma vez (`assets.edit`). A API não faz correção de dado oficial: erro de digitação só o administrador (`assets.correct`) corrige, pela tela "Corrigir dado oficial" do ativo, com documento comprobatório. A mensagem do 422 aponta para essa tela.

## Categorias · Setores · Usuários

CRUD padrão (`index/store/show/update/destroy`):

- `/api/categories` → `api.categories.*` (`search`, `per_page`)
- `/api/sectors` → `api.sectors.*`. A listagem devolve todos os setores, sem paginação nem busca, direto em um array (sem `data`).
- `/api/users` → `api.users.*` (`search` por nome, `sector_id`, `per_page`)
  - `GET /api/users/active` (`api.users.active`): usuários com conta ativa (`is_active`)
  - `GET /api/users/sector/{sectorId}` (`api.users.by-sector`): usuários do setor
- `DELETE /api/users/{user}` não apaga: desativa o usuário. Responde 422 se houver cautela aberta ou se for o próprio usuário.

## Cautelas (`CustodyLogController`)

| Método | URI | Nome |
|---|---|---|
| GET | `/api/custody` | `api.custody.index` |
| POST | `/api/custody` | `api.custody.store` |
| GET | `/api/custody/utils/next-number` | `api.custody.next-number` |
| GET | `/api/custody/{custody}` | `api.custody.show` |
| PUT/PATCH | `/api/custody/{custody}` | `api.custody.update` |
| DELETE | `/api/custody/{custody}` | `api.custody.destroy` |
| PUT | `/api/custody/{custodyLog}/checkin` | `api.custody.checkin` (devolução) |

- Alteração: `notes` e `termUrl`. `signedTermUrl` é recusado (422): o termo assinado só muda pela tela, com justificativa. Cautela já baixada não é alterada (422).
- `assets` lista todos os itens da cautela; `returned_asset_ids` diz quais já foram devolvidos. A devolução de um item só é feita pela tela, com justificativa; `checkin` exige `reason` (justificativa, 5 a 1000 caracteres; 422 em `errors.reason`), devolve os que restam e sela a devolução; sem `CUSTODY_SEAL_KEY` no servidor, responde 422 em `errors.custody` e nada é devolvido.
- `DELETE` responde 422 em `errors.custody` se a cautela já teve devolução, baixa ou papel assinado.
- Ativo em cautela aberta, ainda não devolvido, não muda de status por `/api/assets/{asset}` (422).

## Inventários (`InventoryRecordController`)

| Método | URI | Nome | Permissão |
|---|---|---|---|
| GET | `/api/inventory` | `api.inventory.index` | `inventory.view` |
| POST | `/api/inventory` | `api.inventory.store` | `inventory.create` |
| GET | `/api/inventory/{inventoryRecord}` | `api.inventory.show` | `inventory.view` |
| PUT/PATCH | `/api/inventory/{inventoryRecord}` | `api.inventory.update` | `inventory.create` ou `inventory.approve` |
| DELETE | `/api/inventory/{inventoryRecord}` | `api.inventory.destroy` | papel `admin` |
| PUT | `/api/inventory/{inventoryRecord}/complete` | `api.inventory.complete` | `inventory.create` ou `inventory.approve` |
| PUT | `/api/inventory/{inventoryRecord}/reopen` | `api.inventory.reopen` | `inventory.approve` |

- Listagem: filtros `sector_id`, `status`, `per_page` (15), do mais recente para o mais antigo.
- Status: `Em Andamento` → `Concluído` → `Reaberto` → `Concluído`. Só muda por `complete` e `reopen`.
- Criação: `start_date` e `responsible_user_id` obrigatórios; `commission_number` (gerado como `INV-AAAA-NNNN` se omitido), `sector_id` (vazio = inventário geral), `notes`, `is_commission` e `selected_members` (obrigatório quando é comissão). O responsável é notificado.
- Alteração: `commission_number`, `start_date`, `responsible_user_id`, `notes`. `sector_id` e `status` são recusados.
- `complete` aceita `notes` e grava `end_date`; `reopen` exige `justification` (5 a 255 caracteres) e registra o histórico.
- Inventário concluído não é alterado, concluído de novo nem excluído (422). `reopen` só vale para concluído.
- A conferência de itens (encontrados e não catalogados) existe apenas na tela.

## Manutenções · Notificações

- Manutenção: `/api/assets/{asset}/maintenance` (CRUD `api.maintenance.*`) + `GET /api/maintenance/upcoming?days=30`
  - Só alcança registros do `{asset}` da URL: a listagem traz apenas os dele (`type`, `search`, `per_page`) e registro de outro ativo responde 404.
- **Efeito sobre o ativo** (`POST`, o mesmo da tela): na mesma transação do registro, o ativo passa a `MANUTENCAO`; com `sector_id`, muda para esse setor (sem ele, fica onde está); e `is_upgrade` verdadeiro é recusado (ver abaixo).
- **Upgrade só pela tela**: `POST` com `is_upgrade` verdadeiro responde 422 (`errors.is_upgrade`); `PUT`/`PATCH` não troca o `is_upgrade` de um registro (422) nem a data de um upgrade (422). Upgrade não é excluído (`DELETE` responde 422): é anulado, com motivo, na tela. Registro anulado vem com `annulled_at` preenchido e não entra em totais de custo.
- Recusa com 422 (`errors.asset`): ativo `BAIXADO` ou `EXTRAVIADO` e ativo em cautela aberta.
- Campos do `POST`: `type` (`preventiva` ou `corretiva`), `date` e `description` (até 1000 caracteres) obrigatórios; opcionais `performed_by` (até 255), `cost`, `next_maintenance_date` (posterior a `date`), `notes` e `parts_replaced` (até 2000), `is_upgrade` (só falso) e `sector_id`.
- `PUT`/`PATCH` aceita os mesmos campos, menos `sector_id`, todos opcionais, com as mesmas regras; não muda o ativo.
- Excluir um registro não muda o status do ativo. Concluir a manutenção (voltar a `DISPONIVEL`) é feito na tela.
- `/api/notifications` (`index`), `PATCH /read-all`, `GET /unread-count`, `PATCH /{id}/read` (`id` é UUID)

## Exemplo

```bash
# 1. Login (retorna o token no JSON)
curl -s -X POST http://localhost:8900/api/login \
  -H 'Content-Type: application/json' \
  -d '{"military_id":"<sua-identificação>","password":"<sua-senha>"}'

# 2. Listar ativos com o token
curl -s http://localhost:8900/api/assets \
  -H "Authorization: Bearer <token-do-login>" | head -c 500
```