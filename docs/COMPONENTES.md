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
<x-ui.photo-input model="photos" label="Fotos" :files="$photos" />    {{-- envio de fotos com prévia (Livewire WithFileUploads) --}}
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
