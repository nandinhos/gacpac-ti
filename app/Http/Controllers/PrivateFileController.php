<?php

namespace App\Http\Controllers;

use App\Models\AssetCorrection;
use App\Models\AssetDischarge;
use App\Models\AssetPhoto;
use App\Models\CustodyLog;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega os arquivos do disco privado a quem pode ver o registro dono deles.
 */
class PrivateFileController extends Controller
{
    public function signedDocument(CustodyLog $custodyLog): StreamedResponse
    {
        $this->authorize('view', $custodyLog);

        return $this->serve($custodyLog->signedTermPath());
    }

    public function assetPhoto(AssetPhoto $assetPhoto): StreamedResponse
    {
        abort_unless($assetPhoto->asset, 404);
        $this->authorize('view', $assetPhoto->asset);

        return $this->serve($assetPhoto->url);
    }

    public function correctionDocument(AssetCorrection $assetCorrection): StreamedResponse
    {
        abort_unless(Gate::any(['assets.correct', 'audit.view']), 403);

        return $this->serve($assetCorrection->document_path, $assetCorrection->document_name);
    }

    public function dischargeDocument(AssetDischarge $assetDischarge): StreamedResponse
    {
        abort_unless(Gate::any(['assets.delete', 'audit.view']), 403);

        return $this->serve($assetDischarge->document_path, $assetDischarge->document_name);
    }

    private function serve(?string $path, ?string $name = null): StreamedResponse
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $name);
    }
}
