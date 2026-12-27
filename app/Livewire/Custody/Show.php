<?php

namespace App\Livewire\Custody;

use App\Models\CustodyLog;
use App\Services\CustodyDocumentService;
use App\Services\CustodyService;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Show extends Component
{
    use WithFileUploads;

    public CustodyLog $custodyLog;

    // Signed Document Upload
    public $signedDocument;

    public $uploadJustification = '';

    /** Devolução que receberá o comprovante; nulo quando o envio é do termo. */
    #[Locked]
    public ?int $uploadReturnId = null;

    public $showUploadModal = false;

    public $showRemoveModal = false;

    public $removeJustification = '';

    // Check-in Modal
    public $showCheckinModal = false;

    public $checkinJustification = '';

    public function mount(CustodyLog $custodyLog)
    {
        $this->authorize('view', $custodyLog);

        $this->custodyLog = $custodyLog->load(['user', 'assets']);
    }

    // Signed Document Methods
    public function openUploadModal(?int $returnId = null)
    {
        $this->uploadReturnId = $returnId ? $this->custodyLog->returns()->findOrFail($returnId)->id : null;
        $this->reset('signedDocument', 'uploadJustification');
        $this->resetValidation();
        $this->showUploadModal = true;
        $this->dispatch('open-modal', 'upload-modal');
    }

    public function closeUploadModal()
    {
        $this->showUploadModal = false;
        $this->dispatch('close-modal', 'upload-modal');
        $this->signedDocument = null;
        $this->uploadJustification = '';
    }

    public function uploadSignedDocument(CustodyDocumentService $documents)
    {
        $this->authorize('update', $this->custodyLog);

        $this->validate([
            'signedDocument' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'uploadJustification' => 'required|string|min:5',
        ], [
            'signedDocument.required' => 'Selecione um arquivo.',
            'signedDocument.mimes' => 'O arquivo deve ser PDF, JPG ou PNG.',
            'signedDocument.max' => 'O arquivo deve ter no máximo 10MB.',
            'uploadJustification.required' => 'Informe a justificativa.',
            'uploadJustification.min' => 'A justificativa deve ter pelo menos 5 caracteres.',
        ]);

        $return = $this->uploadReturnId ? $this->custodyLog->returns()->findOrFail($this->uploadReturnId) : null;
        $documents->attach($this->custodyLog, $this->signedDocument, $this->uploadJustification, $return);

        $this->closeUploadModal();
        $this->custodyLog->refresh();

        session()->flash('message', $return ? 'Comprovante de devolução assinado enviado com sucesso!' : 'Documento assinado enviado com sucesso!');
    }

    public function openRemoveModal()
    {
        $this->showRemoveModal = true;
        $this->dispatch('open-confirm-remove-document-modal');
    }

    public function closeRemoveModal()
    {
        $this->showRemoveModal = false;
        $this->dispatch('close-confirm-remove-document-modal');
        $this->removeJustification = '';
    }

    public function removeSignedDocument(CustodyDocumentService $documents)
    {
        $this->authorize('update', $this->custodyLog);

        $this->validate([
            'removeJustification' => 'required|string|min:5',
        ], [
            'removeJustification.required' => 'Informe a justificativa para remoção.',
            'removeJustification.min' => 'A justificativa deve ter pelo menos 5 caracteres.',
        ]);

        $documents->removeTerm($this->custodyLog, $this->removeJustification);

        $this->closeRemoveModal();
        $this->custodyLog->refresh();

        session()->flash('message', 'Documento removido com sucesso. O arquivo continua no histórico de documentos.');
    }

    public function downloadSignedDocument()
    {
        $this->authorize('view', $this->custodyLog);

        if ($path = $this->custodyLog->signedTermPath()) {
            return Storage::disk('local')->download($path);
        }
    }

    public function downloadDocument(int $id)
    {
        $document = $this->custodyLog->documents()->findOrFail($id);
        // O removido pode ser de outra pessoa, enviado por engano.
        $this->authorize($document->removed_at ? 'update' : 'view', $this->custodyLog);

        abort_unless(Storage::disk('local')->exists($document->path), 404);

        return Storage::disk('local')->download($document->path);
    }

    // Check-in Methods
    public function openCheckinModal()
    {
        $this->showCheckinModal = true;
        $this->dispatch('open-confirm-checkin-modal');
    }

    public function closeCheckinModal()
    {
        $this->showCheckinModal = false;
        $this->dispatch('close-confirm-checkin-modal');
        $this->checkinJustification = '';
    }

    public function performCheckin(CustodyService $service)
    {
        $this->authorize('update', $this->custodyLog);

        $this->validate([
            'checkinJustification' => 'required|string|min:5',
        ], [
            'checkinJustification.required' => 'Informe o motivo da baixa.',
            'checkinJustification.min' => 'O motivo deve ter pelo menos 5 caracteres.',
        ]);

        $service->checkin($this->custodyLog, $this->checkinJustification);

        $this->closeCheckinModal();
        $this->custodyLog->refresh();

        session()->flash('message', 'Cautela baixada com sucesso! Imprima o comprovante em Devoluções e colha a assinatura.');
    }

    public function render()
    {
        $term = $this->custodyLog->currentTerm();

        return view('livewire.custody.show', [
            'authors' => $this->custodyLog->itemAuthors(),
            'term' => $term,
            'termOutdated' => $this->custodyLog->isTermOutdated(),
            'returns' => $this->custodyLog->returns()->with(['documents.uploader', 'custodyLog'])->get(),
            'pastTerms' => $this->custodyLog->documents()->with(['uploader', 'remover'])->whereNull('custody_return_id')
                ->when($term, fn ($query) => $query->whereKeyNot($term->id))->get(),
        ])->layout('layouts.sgaiti');
    }
}
