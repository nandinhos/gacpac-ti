---
title: README
type: note
permalink: gacpac-ti/readme
---

# SGTI-GAC — Sistema de Gestão de TI do GAC-PAC

**Sistema de Gestão de TI para Unidades Militares da Força Aérea Brasileira**

Controle de ativos de TI, cautelas (empréstimos), inventários, manutenções e pessoal militar, com interface web reativa, API REST autenticada e relatórios em PDF.

---

## 🧱 Stack

| Camada | Tecnologia |
|---|---|
| Runtime | PHP 8.4 via Laravel Sail (Docker) |
| Backend | Laravel 13 + Livewire 4 |
| Frontend | Blade + Tailwind CSS 3 + Vite 7 |
| Banco | PostgreSQL (container `pgsql`) |
| Auth Web | Sessão Laravel + throttle de login |
| Auth API | Laravel Sanctum (tokens) |
| Autorização | Spatie Laravel Permission (papéis e permissões) |
| Relatórios | DomPDF (PDF de cautelas e inventários) |
| Testes | Pest/PHPUnit (`php artisan test`) |

> Porta HTTP local: **8900** (`APP_PORT=8900` → http://localhost:8900)

---

## 🚀 Quick Start

Pré-requisitos: Docker + Docker Compose (Sail cuida do resto).

```bash
# 1. Subir os containers
docker compose up -d --build

# 2. Gerar chave, migrar e criar papéis e permissões (dentro do Sail)
docker compose exec laravel.test php artisan key:generate
# crie também a CUSTODY_SEAL_KEY no .env: veja "Chave do selo das devoluções" no INSTALL.md
docker compose exec laravel.test php artisan migrate --seed
docker compose exec laravel.test php artisan storage:link
docker compose exec laravel.test php artisan app:criar-admin   # pede nome, e-mail e senha

# 3. Frontend (primeira vez ou após mudar CSS/JS)
docker compose exec laravel.test npm install
docker compose exec laravel.test npm run build

# 4. Acessar
# http://localhost:8900/login (com o administrador criado no passo 2)
```

O banco novo nasce sem dados fictícios e sem usuários. Não existe senha padrão. Usuários de teste (só fora de produção): veja o [INSTALL.md](./INSTALL.md#usuários-de-teste-opcional).

Guia completo: [INSTALL.md](./INSTALL.md)

### Dados de exemplo

```bash
docker compose exec laravel.test php artisan demo:load    # carrega; repetir não duplica
docker compose exec laravel.test php artisan demo:clear   # apaga só o exemplo; aborta se dado real depender dele
```

Os dois pedem confirmação e recusam produção, salvo `--force`.

---

## 📂 Estrutura do Projeto

```
├── app/
│   ├── Http/Controllers/   # Controllers web + API (Auth, Asset, Custody…)
│   ├── Http/Requests/      # FormRequests (validação: Store/Update + throttle)
│   ├── Livewire/           # Componentes reativos (Assets, Custody, Inventory…)
│   ├── Models/             # Asset, CustodyLog, InventoryRecord, User, Sector…
│   ├── Services/           # Regra de negócio (CustodyService, AssetService…)
│   └── Notifications/      # Notificações de ativos, cautelas, manutenção
├── resources/views/
│   ├── components/ui/      # Design system Blade (x-ui:button, x-ui:card…)
│   ├── livewire/           # Views dos componentes Livewire
│   └── layouts/            # app, guest, print
├── routes/
│   ├── web.php             # Rotas web (auth + Livewire)
│   └── api.php             # 51 rotas API REST (prefixo api.)
├── database/
│   ├── migrations/         # Schema PostgreSQL
│   └── seeders/            # Papéis e permissões e usuários de teste
├── tests/                  # Suíte automatizada (Feature + Unit)
├── docs/                   # Documentação técnica
└── docker/                 # nginx.conf do Sail
```

---

## 🎯 Funcionalidades

- **Ativos:** cadastro, fotos, categorias, status, manutenções, ficha em PDF e descarga com documento
- **Dados oficiais:** descrição, BMP (patrimônio), série, marca, modelo e código interno não mudam depois de preenchidos; erro de digitação só o administrador corrige, com documento comprobatório
- **Configuração real:** nos computadores, de fábrica e atual por componente, com upgrades, custo, histórico e fotos de evidência
- **Cautelas:** emissão, devolução total ou por item com selo e comprovante, termo com a configuração do dia da entrega e papel assinado
- **Inventários:** comissões, conferência por câmera (QR da etiqueta) ou digitação, itens não catalogados, reabertura
- **Etiquetas:** QR Code do BMP gerado no próprio servidor, uma ou várias em folha A4
- **Busca global:** ativo (BMP, código, série, descrição), cautela (número) e militar (nome) no cabeçalho de toda tela, conforme a permissão de cada um
- **Uso no celular e acessibilidade:** telas a partir de 360 px, operação por teclado e verificação automática WCAG 2.1 AA; as ações em andamento aparecem na tela e não disparam duas vezes
- **Pessoal:** militares com posto/graduação da FAB, vínculo com setores
- **Dashboard e notificações:** estatísticas, atividades recentes e avisos
- **Relatórios e auditoria:** exportação em PDF e registro do que foi alterado, por quem e quando
- **API REST:** 51 endpoints sob `http://localhost:8900/api` — ver [docs/API.md](./docs/API.md)

No celular, a câmera só abre em endereço **https** (fora do próprio computador). Sem isso, a conferência é feita pela digitação do código.

---

## 🌐 API

**Base URL:** `http://localhost:8900/api` · **Auth:** Bearer token Sanctum (`POST /api/login`) · **Limite:** 60 req/min

Recursos: `assets`, `categories`, `custody`, `inventory`, `maintenance`, `sectors`, `users`, `notifications`, `me`, `health`.

Referência completa: [docs/API.md](./docs/API.md)

---

## 🧪 Testes

```bash
docker compose exec laravel.test php artisan test
```

Os fluxos de tela têm cenários de navegador em `tests/visual/`, rodados pela validação visual (`bash .loop-enginner/visual/gate2.sh`, que também roda a suíte, o Pint e o build).

Suíte automatizada (Feature + Unit) cobrindo auth, ativos, fotos, cautelas, API e permissões. Nenhum teste deve ser pulado ou removido para "fazer passar" — teste vermelho é requisito a corrigir.

---

## 📚 Documentação

| Documento | Conteúdo |
|---|---|
| [INSTALL.md](./INSTALL.md) | Instalação passo a passo com Sail |
| [QUICKSTART.md](./QUICKSTART.md) | Ativação do fluxo DEVORQ com IA |
| [ROADMAP.md](./ROADMAP.md) | Fases de mitigação técnica (concluídas) |
| [CONTRIBUTING.md](./CONTRIBUTING.md) | Como contribuir (Sail + Git + commits) |
| [docs/METODOLOGIA.md](./docs/METODOLOGIA.md) | Filosofia, fluxo DEVORQ e Definition of Done |
| [docs/MAPA.md](./docs/MAPA.md) | Grafo do projeto (módulos, papéis, entrega) |
| [docs/ARCHITECTURE.md](./docs/ARCHITECTURE.md) | Arquitetura e fluxos principais |
| [docs/API.md](./docs/API.md) | Referência da API REST |

---

## 👥 Contexto Militar

Desenvolvido para unidades da **Força Aérea Brasileira (FAB)**:

- Hierarquia e postos/graduações (oficiais, graduados, praças)
- Processos de cautela e inventário militares
- Papéis via Spatie (guard `web`): `admin` (todas as permissões), `operator`, `auditor`, `viewer`

---

**Uso interno das Unidades Militares da FAB · Versão 1.0.0 · Atualizado em 2026-12-28**
