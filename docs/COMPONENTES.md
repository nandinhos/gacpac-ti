---
permalink: gacpac-ti/docs/componentes
title: COMPONENTES
type: note
---

# Componentes

Antes de criar markup, use um destes (`resources/views/components`). Foco `fab-blue`, cantos `rounded-md`.

## Ações
```blade
<x-primary-button>Salvar</x-primary-button>                            {{-- type="submit" --}}
<x-secondary-button :href="route('assets.index')">Voltar</x-secondary-button>
<x-danger-button wire:click="delete">Excluir</x-danger-button>          {{-- com href, viram <a> --}}
<x-ui.icon-button label="Excluir ativo" danger wire:click="confirmDelete(1)">svg</x-ui.icon-button>
<x-dropdown><x-slot name="trigger">Menu</x-slot><x-slot name="content"><x-dropdown-link href="/perfil">Perfil</x-dropdown-link></x-slot></x-dropdown>
<x-nav-link href="/" :active="true">Início</x-nav-link> <x-responsive-nav-link href="/">Início</x-responsive-nav-link>
```

## Formulários
```blade
<x-input-label for="nome" value="Nome" />
<x-text-input id="nome" wire:model="name" />
<x-select wire:model="status"><option value="">Todos</option></x-select>
<x-textarea wire:model="notes" rows="4" />
<x-input-error :messages="$errors->get('name')" />
<x-auth-session-status :status="session('status')" />
```

## Listagem
Uma só marcação: abaixo de `md` cada linha vira cartão. `label` é o nome da coluna no cartão; `actions` vai para o rodapé.
```blade
<x-ui.table>
    <x-slot name="head"><x-ui.th sort="name">Nome</x-ui.th><x-ui.th align="right">Ações</x-ui.th></x-slot>
    @forelse ($items as $item)
        <tr wire:key="item-{{ $item->id }}">
            <x-ui.td label="Nome">{{ $item->name }}</x-ui.td>
            <x-ui.td actions>...</x-ui.td>
        </tr>
    @empty
        <x-ui.empty-row :colspan="2" message="Nada encontrado." />
    @endforelse
</x-ui.table>
```
`<x-ui.table scroll="max-h-96">` limita a altura e mantém o cabeçalho fixo.

`x-ui.th sort="campo"` exige o trait `App\Traits\WithSorting` no componente Livewire:
```php
protected function sortableFields(): array { return ['name', 'created_at']; }
protected function defaultSort(): array { return ['name', 'asc']; }
// na consulta: $this->applySort(Model::query())->paginate(15)   (desempata por id)
```

## Página e mensagens
```blade
<x-ui.page-header title="Ativos" subtitle="Equipamentos cadastrados">
    <x-slot name="actions"><x-primary-button :href="route('assets.create')">Novo</x-primary-button></x-slot>
</x-ui.page-header>
<x-ui.card>Conteúdo</x-ui.card>
<x-ui.alert type="success">Salvo.</x-ui.alert>                      {{-- success, error, warning, info --}}
<x-ui.badge :status="$asset->status" />                             {{-- AssetStatus --}}
<x-ui.badge color="green">Ativo</x-ui.badge>                        {{-- gray, blue, green, yellow, orange, red, purple --}}
<x-ui.demo-badge :record="$asset" />                               {{-- selo "Exemplo" se is_demo --}}
<x-ui.photo-input model="photos" label="Fotos" :files="$photos" />    {{-- envio de fotos pela câmera ou galeria, com prévia (Livewire WithFileUploads) --}}
<x-ui.file-button wire:model="photos">Tirar foto</x-ui.file-button>   {{-- botão de 44 px sobre um campo de arquivo escondido --}}
<x-ui.evidence-photo :photo="$photo" :index="0" />                 {{-- miniatura de evidência; amplia no x-photo-lightbox --}}
```

## Telas de acesso (login e senha)
```blade
<x-auth.card titulo="Redefinir Senha">                             {{-- fundo, cartão, logotipo e nome do sistema; sem titulo no login --}}
    <x-auth.label for="email">E-mail</x-auth.label>                {{-- rótulo claro sobre o fundo escuro --}}
    <x-auth.input id="email" type="email" name="email" />
    <x-auth.button>Redefinir Senha</x-auth.button>
</x-auth.card>
```

## Janelas e mídia
```blade
<x-confirm-modal id="delete-modal" title="Excluir" message="Confirma?">   {{-- abre com o evento open-confirm-delete-modal --}}
    <x-slot name="body">Campos ou resumo (opcional)</x-slot>
    <x-danger-button wire:click="delete">Excluir</x-danger-button>
</x-confirm-modal>
<x-modal name="reopen-modal" title="Reabrir" :show="$showReopenModal">Conteúdo</x-modal>
<x-photo-lightbox :photos="$assetPhotos" />
<x-application-logo class="h-8 text-fab-blue" />
<x-skip-link />                                    {{-- primeiro item do body; leva a main#conteudo (já está nos layouts) --}}
<x-live-region />                                  {{-- regiões aria-live; anunciam erros e x-ui.alert (já está nos layouts) --}}
```

## O que cada componente garante
Vale para o componente como está; o que aparece em "a tela faz" continua por conta de quem o usa.

| Componente | Garante | A tela faz |
|---|---|---|
| `x-primary-button`, `x-secondary-button`, `x-danger-button` | É `button` ou `a` de verdade (Tab, Enter), foco visível, contraste AA, também com o ponteiro em cima | Texto que diga a ação |
| `x-ui.icon-button` | Nome acessível e dica: sem `label` dá erro. Área de 40 px, foco visível | `label` que diga o alvo da ação; `aria-hidden` no ícone |
| `x-dropdown`, `x-dropdown-link` | Esc fecha e devolve o foco ao gatilho | Gatilho que seja `button`, com nome e `aria-expanded` |
| `x-nav-link`, `x-responsive-nav-link` | `aria-current="page"` no item com `:active="true"` | `nav` com `aria-label` em volta |
| `x-input-label` | É um `label` | `for` igual ao `id` do campo |
| `x-text-input`, `x-select`, `x-textarea` | Foco visível; com `x-input-error` na tela, recebem `aria-invalid` e `aria-describedby` | `id` e rótulo (`x-input-label`); sem rótulo visível, `aria-label` |
| `x-input-error` | Mensagem ligada ao campo do erro e anunciada | Passar `$errors->get('campo')` |
| `x-auth-session-status`, `x-auth.*` | Contraste AA sobre o fundo escuro, também no texto de exemplo do `x-auth.input`; `x-auth.card` tem um `h1` (escondido no login) | `for`/`id` no rótulo |
| `x-ui.table`, `x-ui.th`, `x-ui.td`, `x-ui.empty-row` | `th scope="col"`, `aria-sort` e ordenação por botão; uma só marcação no celular | Coluna sem texto leva `<span class="sr-only">`; caixa de seleção leva `aria-label` |
| `x-ui.page-header` | O único `h1` da tela | Uma vez por tela; seções abaixo começam em `h2` |
| `x-ui.card` | Só a moldura | Título da seção em `h2` |
| `x-ui.alert` | `role` de aviso ou erro; sucesso e erro são anunciados uma vez só | Texto que se entenda sem a cor |
| `x-ui.badge`, `x-ui.demo-badge` | Cores da paleta com contraste AA; o estado vem escrito | Cor própria: usar `getContrastColor` (trait `WithContrastColor`) |
| `x-ui.photo-input` | Campo de arquivo rotulado, erros ligados, prévia com `alt` | `label` que diga que foto é |
| `x-ui.file-button` | Campo de arquivo alcançável pelo teclado, com foco visível no botão | Texto do botão |
| `x-ui.evidence-photo` | Botão "Ampliar foto", alcançável pelo teclado | — |
| `x-modal`, `x-confirm-modal` | `role="dialog"`, `aria-modal`, título `h2` ligado, foco preso, Esc fecha, foco volta a quem abriu; `x-confirm-modal` começa em Cancelar | Título; botão que abre seja alcançável pelo teclado |
| `x-photo-lightbox` | Diálogo com foco preso, Esc, setas e botões nomeados | — |
| `x-skip-link`, `x-live-region` | Primeiro Tab pula para `main#conteudo`; erros e avisos são lidos | Já estão nos layouts |
| `x-application-logo` | Desenho | Sozinho, `role="img"` e `aria-label` |

### Cor e título
- Cinza, verde, amarelo, laranja e vermelho como **texto** são escurecidos em `tailwind.config.js` (`textColor`). Cinza claro (`text-gray-300`) só em enfeite.
- Fundo colorido com texto branco: tom 700 para verde, amarelo e laranja.
- Um `h1` por tela, antes de qualquer título, e sem pular nível. Nome de grupo de menu não é título.

`tests/visual/acessibilidade.mjs` cobra isso com o axe (WCAG 2.1 AA) nas telas, a 1366 e 390 px; `teclado.mjs` e `cautela-teclado.mjs`, o uso sem mouse. Leitor de tela continua sendo teste humano.

A paginação é a cópia em `resources/views/vendor/livewire/tailwind.blade.php`: ao atualizar o Livewire, compare com a original.
