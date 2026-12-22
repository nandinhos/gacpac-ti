<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Ordenação das listagens. Campo e direção vêm da URL, por isso só valem os da lista permitida.
 */
trait WithSorting
{
    #[Url(history: true)]
    public $sortField = '';

    #[Url(history: true)]
    public $sortDirection = 'asc';

    /**
     * @return list<string>
     */
    abstract protected function sortableFields(): array;

    /**
     * @return array{0: string, 1: string} campo e direção
     */
    protected function defaultSort(): array
    {
        return ['id', 'asc'];
    }

    /**
     * @return array{0: string, 1: string} campo e direção em vigor
     */
    public function currentSort(): array
    {
        if (! in_array($this->sortField, $this->sortableFields(), true)) {
            return $this->defaultSort();
        }

        return [$this->sortField, $this->sortDirection === 'desc' ? 'desc' : 'asc'];
    }

    public function sortBy($field)
    {
        if (! in_array($field, $this->sortableFields(), true)) {
            return;
        }

        [$current, $direction] = $this->currentSort();

        $this->sortDirection = $current === $field && $direction === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;
    }

    protected function applySort(Builder $query): Builder
    {
        [$field, $direction] = $this->currentSort();

        return $query->orderBy($field, $direction)->orderBy($query->getModel()->getQualifiedKeyName(), $direction);
    }
}
