<?php

namespace App\Livewire\Custody;

use App\Models\CustodyReturn;
use Livewire\Component;

class PrintReturn extends Component
{
    public CustodyReturn $custodyReturn;

    public function mount(CustodyReturn $custodyReturn)
    {
        $this->authorize('view', $custodyReturn->custodyLog);

        $this->custodyReturn = $custodyReturn;
    }

    public function render()
    {
        return view('livewire.custody.print-return', [
            'data' => $this->custodyReturn->data(),
            'status' => $this->custodyReturn->status(),
        ])->layout('layouts.print');
    }
}
