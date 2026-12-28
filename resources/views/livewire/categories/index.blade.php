<div>
    <x-ui.page-header :title="__('Categorias')">
        @can('create', \App\Models\Category::class)
            <x-slot name="actions">
                <x-primary-button :href="route('categories.create')" wire:navigate>
                    <svg class="w-4 h-4 mr-2" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    {{ __('Nova Categoria') }}
                </x-primary-button>
            </x-slot>
        @endcan
    </x-ui.page-header>

    <x-ui.card>
        {{-- Mensagens de feedback --}}
        @if (session()->has('message'))
            <x-ui.alert type="success" class="mb-6">{{ session('message') }}</x-ui.alert>
        @endif

        @if (session()->has('error'))
            <x-ui.alert type="error" class="mb-6">{{ session('error') }}</x-ui.alert>
        @endif

        <div class="mb-6 flex flex-wrap items-center gap-4">
            <x-text-input wire:model.live.debounce.300ms="search" type="text" placeholder="Buscar por nome da categoria..." class="w-full md:w-auto md:flex-1" />
            <x-select wire:model.live="parentId" aria-label="Filtrar por categoria pai" class="w-full md:w-64">
                <option value="">Todas as categorias</option>
                <option value="root">Somente categorias raiz</option>
                @foreach($allCategories as $cat)
                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                @endforeach
            </x-select>
        </div>

        <x-ui.table>
            <x-slot name="head">
                <x-ui.th sort="name">Categoria / Descrição</x-ui.th>
                <x-ui.th>Hierarquia</x-ui.th>
                <x-ui.th sort="assets_count" align="center">Ativos</x-ui.th>
                <x-ui.th align="right">Ações</x-ui.th>
            </x-slot>

            @forelse ($categories as $category)
                <tr wire:key="category-row-{{ $category->id }}">
                    <x-ui.td label="Categoria">
                        <div class="flex items-center">
                            @if($category->color)
                                <span class="w-2.5 h-2.5 shrink-0 rounded-full mr-3 shadow-sm" style="background-color: {{ $category->color }}"></span>
                            @else
                                <span class="w-2.5 h-2.5 shrink-0 rounded-full mr-3 bg-gray-200 shadow-sm border border-gray-300"></span>
                            @endif
                            <span class="font-bold text-gray-900">{{ $category->name }}</span> <x-ui.demo-badge :record="$category" />
                        </div>
                        @if($category->description)
                            <div class="text-xs text-gray-400 mt-1">{{ \Illuminate\Support\Str::limit($category->description, 60) }}</div>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Hierarquia">
                        @if($category->parent)
                            <div class="text-xs uppercase text-gray-400">{{ $category->parent->name }}</div>
                            <div class="text-gray-600">&rsaquo; {{ $category->name }}</div>
                        @else
                            <x-ui.badge>Raiz</x-ui.badge>
                        @endif

                        @if($category->children_count > 0)
                            <div class="mt-1 text-xs text-fab-blue">+ {{ $category->children_count }} subcategorias</div>
                        @endif
                    </x-ui.td>
                    <x-ui.td label="Ativos" align="center">
                        <x-ui.badge :color="$category->assets_count > 0 ? 'blue' : 'gray'">{{ $category->assets_count }} Ativos</x-ui.badge>
                    </x-ui.td>
                    <x-ui.td actions>
                        @can('update', $category)
                            <x-ui.icon-button label="Editar Categoria" :href="route('categories.edit', $category)" wire:navigate>
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
                        @can('delete', $category)
                            <x-ui.icon-button label="Excluir Categoria" danger wire:click="confirmDelete({{ $category->id }})">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </x-ui.icon-button>
                        @endcan
                    </x-ui.td>
                </tr>
            @empty
                <x-ui.empty-row :colspan="4" message="Nenhuma categoria encontrada" />
            @endforelse
        </x-ui.table>

        @if($categories->hasPages())
            <div class="mt-4">
                {{ $categories->links() }}
            </div>
        @endif
    </x-ui.card>

    <x-confirm-modal
        id="delete-modal"
        title="Excluir Categoria"
        :message="'Tem certeza que deseja excluir a categoria '.$confirmingName.'? Esta ação não poderá ser desfeita e só será permitida se não houver ativos ou subcategorias vinculadas.'"
        cancelText="Cancelar"
    >
        <x-danger-button type="button" wire:click="delete({{ (int) $confirmingDelete }})" class="w-full justify-center sm:ml-3 sm:w-auto">
            Excluir
        </x-danger-button>
    </x-confirm-modal>
</div>
