<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Services\AssetLabelService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AssetLabelController extends Controller
{
    public function __construct(private readonly AssetLabelService $labels) {}

    public function show(Asset $asset)
    {
        $this->authorize('assets.view');

        return $this->labels->pdf(collect([$asset]))->stream('etiqueta-ativo-'.$asset->id.'.pdf');
    }

    /** Os escolhidos na lista, em um só PDF. */
    public function index(Request $request)
    {
        $this->authorize('assets.view');

        $validator = Validator::make($request->query(), [
            'ids' => ['bail', 'required', 'string', 'regex:/^\d{1,18}(,\d{1,18})*$/D'],
        ], [
            'ids.required' => 'Selecione ao menos um ativo.',
            'ids.string' => 'Seleção inválida.',
            'ids.regex' => 'Seleção inválida.',
        ]);

        if ($validator->fails()) {
            $this->refuse($validator->errors()->first('ids'));
        }

        $ids = array_unique(explode(',', $validator->validated()['ids']));
        $max = config('labels.max_per_print');

        if (count($ids) > $max) {
            $this->refuse("Imprima no máximo {$max} etiquetas por vez.");
        }

        $assets = Asset::whereKey($ids)->orderBy('name')->orderBy('id')->get();

        if ($assets->isEmpty()) {
            $this->refuse('Nenhum dos ativos escolhidos existe.');
        }

        // Cem imagens passam dos 128 MB padrão do gerador de PDF.
        ini_set('memory_limit', '512M');

        return $this->labels->pdf($assets)->stream('etiquetas-'.now()->format('YmdHis').'.pdf');
    }

    /** Volta à lista com a mensagem; a geração abre em outra aba. */
    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['ids' => $message])->redirectTo(route('assets.index'));
    }
}
