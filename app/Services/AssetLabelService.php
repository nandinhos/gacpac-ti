<?php

namespace App\Services;

use App\Models\Asset;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Collection;

/**
 * Etiqueta do ativo: o QR é gerado no próprio servidor, sem serviço externo.
 */
class AssetLabelService
{
    /** Imagem PNG do QR, pronta para o `src` de uma `<img>`. */
    public function qr(Asset $asset): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
            'scale' => 8,
        ])))->render($asset->labelCode());
    }

    /**
     * @param  Collection<int, Asset>  $assets
     */
    public function pdf(Collection $assets): DomPdf
    {
        $columns = (int) config('labels.columns');
        $rows = (int) config('labels.rows');

        return Pdf::loadView('reports.pdf.asset-labels', [
            'pages' => $assets
                ->map(fn (Asset $asset) => ['asset' => $asset, 'code' => $asset->labelCode(), 'qr' => $this->qr($asset)])
                ->chunk($columns * $rows)
                ->map(fn (Collection $page) => $page->values()),
            'columns' => $columns,
            // Área útil do A4 com margem de 10 mm (a folga de 1 mm evita uma página em branco).
            'width' => round(190 / $columns, 2),
            'height' => round(276 / $rows, 2),
        ])->setPaper('a4');
    }
}
