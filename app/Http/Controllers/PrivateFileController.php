<?php

namespace App\Http\Controllers;

use App\Models\AssetPhoto;
use App\Models\CustodyLog;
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

    private function serve(?string $path): StreamedResponse
    {
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
