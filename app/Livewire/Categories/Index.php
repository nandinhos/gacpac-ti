<?php

namespace App\Livewire\Categories;

use App\Models\Category;
use App\Support\InputRules;
use App\Traits\IgnoresInvalidFilters;
use App\Traits\WithSorting;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use IgnoresInvalidFilters;
    use WithPagination;
    use WithSorting;

    public $search = '';

    public $parentId = '';

    protected $queryString = [
        'search' => ['except' => ''],
        'parentId' => ['except' => ''],
    ];

    protected function sortableFields(): array
    {
        return ['name', 'assets_count'];
    }

    protected function defaultSort(): array
    {
        return ['name', 'asc'];
    }

    public function updatedSearch()
    {
        $this->resetPage();
    }

    public function updatedParentId()
    {
        $this->resetPage();
    }

    public $confirmingDelete = null;

    public string $confirmingName = '';

    public function confirmDelete($id)
    {
        $category = Category::findOrFail($id);
        $this->authorize('delete', $category);

        $this->confirmingDelete = $category->id;
        $this->confirmingName = $category->name;
        $this->dispatch('open-confirm-delete-modal');
    }

    public function delete($id)
    {
        $category = Category::findOrFail($id);
        $this->authorize('delete', $category);

        $this->dispatch('close-confirm-delete-modal');

        // Verifica se tem ativos vinculados
        if ($category->assets()->count() > 0) {
            session()->flash('error', 'Não é possível excluir: existem ativos vinculados a esta categoria.');

            return;
        }

        // Verifica se tem categorias filhas
        if ($category->children()->count() > 0) {
            session()->flash('error', 'Não é possível excluir: existem subcategorias vinculadas.');

            return;
        }

        $category->delete();
        $this->dispatch('category-deleted');
        session()->flash('message', 'Categoria excluída com sucesso.');
    }

    public function mount()
    {
        $this->authorize('viewAny', Category::class);
    }

    protected function filterRules(): array
    {
        return [
            'search' => InputRules::filterText(),
            'parentId' => ['nullable', 'regex:/^(root|[0-9]{1,18})$/'],
        ];
    }

    public function render()
    {
        $this->ignoreInvalidFilters();

        $query = Category::with(['parent', 'children'])
            ->withCount('assets');

        if ($this->search) {
            $query->whereLike('name', '%'.$this->search.'%');
        }

        if ($this->parentId === 'root') {
            $query->whereNull('parent_id');
        } elseif ($this->parentId) {
            $query->where('parent_id', $this->parentId);
        }

        $categories = $this->applySort($query)->paginate(15);

        // Carrega todas as categorias para o filtro de pai
        $allCategories = Category::orderBy('name')->get();

        return view('livewire.categories.index', [
            'categories' => $categories,
            'allCategories' => $allCategories,
        ])->layout('layouts.sgaiti');
    }
}
