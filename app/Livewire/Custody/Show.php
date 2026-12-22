<?php

namespace App\Livewire\Custody;

use App\Enums\AssetStatus;
use App\Models\CustodyLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

class Show extends Component
{
    use WithFileUploads;

    public CustodyLog $custodyLog;

    // Signed Document Upload
    public $signedDocument;

    public $uploadJustification = '';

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
    public function openUploadModal()
    {
        $this->showUploadModal = true;
    }

    public function closeUploadModal()
    {
        $this->showUploadModal = false;
        $this->signedDocument = null;
        $this->uploadJustification = '';
    }

    public function uploadSignedDocument()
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

        $path = $this->signedDocument->store('signed-documents', 'local');

        $this->custodyLog->update([
            'signed_term_url' => $path,
            'signed_document_uploaded_at' => now(),
            'signed_document_justification' => $this->uploadJustification,
        ]);

        $this->closeUploadModal();
        $this->custodyLog->refresh();

        $this->dispatch('notify', message: 'Documento assinado enviado com sucesso!', type: 'success');
    }

    public function openRemoveModal()
    {
        $this->showRemoveModal = true;
    }

    public function closeRemoveModal()
    {
        $this->showRemoveModal = false;
        $this->removeJustification = '';
    }

    public function removeSignedDocument()
    {
        $this->authorize('update', $this->custodyLog);

        $this->validate([
            'removeJustification' => 'required|string|min:5',
        ], [
            'removeJustification.required' => 'Informe a justificativa para remoção.',
            'removeJustification.min' => 'A justificativa deve ter pelo menos 5 caracteres.',
        ]);

        // Delete file from storage
        if ($path = $this->custodyLog->signedTermPath()) {
            Storage::disk('local')->delete($path);
        }

        $this->custodyLog->update([
            'signed_term_url' => null,
            'signed_document_removed_at' => now(),
            'signed_document_removal_justification' => $this->removeJustification,
        ]);

        $this->closeRemoveModal();
        $this->custodyLog->refresh();

        $this->dispatch('notify', message: 'Documento removido com sucesso.', type: 'info');
    }

    public function downloadSignedDocument()
    {
        $this->authorize('view', $this->custodyLog);

        if ($path = $this->custodyLog->signedTermPath()) {
            return Storage::disk('local')->download($path);
        }
    }

    // Check-in Methods
    public function openCheckinModal()
    {
        $this->showCheckinModal = true;
    }

    public function closeCheckinModal()
    {
        $this->showCheckinModal = false;
        $this->checkinJustification = '';
    }

    public function performCheckin()
    {
        $this->authorize('update', $this->custodyLog);

        $this->validate([
            'checkinJustification' => 'required|string|min:5',
        ], [
            'checkinJustification.required' => 'Informe o motivo da baixa.',
            'checkinJustification.min' => 'O motivo deve ter pelo menos 5 caracteres.',
        ]);

        DB::transaction(function () {
            $this->custodyLog->update([
                'checkin_date' => now(),
                'notes' => $this->custodyLog->notes
                    ? $this->custodyLog->notes."\n\n[BAIXA] ".now()->format('d/m/Y H:i').': '.$this->checkinJustification
                    : '[BAIXA] '.now()->format('d/m/Y H:i').': '.$this->checkinJustification,
            ]);

            // Release assets
            foreach ($this->custodyLog->assets as $asset) {
                $asset->update(['status' => AssetStatus::DISPONIVEL, 'custodian_user_id' => null]);
            }
        });

        $this->closeCheckinModal();
        $this->custodyLog->refresh();

        $this->dispatch('notify', message: 'Cautela baixada com sucesso!', type: 'success');
    }

    public function render()
    {
        return view('livewire.custody.show')->layout('layouts.sgaiti');
    }
}
