<?php

namespace App\Livewire;

use App\Services\GlobalSearchService;
use Livewire\Component;

class GlobalSearch extends Component
{
    public $term = '';

    public function render(GlobalSearchService $search)
    {
        $term = $search->term($this->term);

        return view('livewire.global-search', [
            'ready' => $term !== null,
            'groups' => $term === null ? [] : $search->search(auth()->user(), $term),
        ]);
    }
}
