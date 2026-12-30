<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\UnreadableSheet;
use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\ProductImport;
use App\Support\Period;
use App\Support\ProductSheet;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Importer une liste : coller ou choisir un fichier, vérifier, puis enregistrer. Rien n'est écrit avant l'accord. */
class ProductImportController extends Controller
{
    /** Minutes pour relire la liste avant de l'enregistrer. */
    private const KEEP = 60;

    public function create(Request $request): View
    {
        $store = $this->currentStore($request);

        return view('admin.products.import', ['count' => $store->products()->count(), 'max' => $store->maxProducts()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'text' => ['required_without:file', 'nullable', 'string', 'max:100000'],
            'file' => ['nullable', 'file', 'max:'.ProductSheet::MAX_KB],
        ], [
            'text.required_without' => 'Collez votre liste, ou choisissez un fichier.',
            'text.max' => 'Cette liste est trop longue. Collez-la en plusieurs fois.',
            'file.max' => 'Fichier trop lourd (4 Mo au plus). Gardez seulement la liste, sans images.',
            'file.uploaded' => 'Le fichier n\'est pas arrivé. Vérifiez votre connexion et réessayez.',
        ]);

        try {
            $rows = $request->hasFile('file')
                ? ProductSheet::fromFile($request->file('file')->getRealPath())
                : ProductSheet::fromText($data['text']);
        } catch (UnreadableSheet $e) {
            return back()->withInput($request->only('text'))->withErrors([$request->hasFile('file') ? 'file' : 'text' => $e->getMessage()]);
        }

        $token = Str::random(24);
        Cache::put($this->key($request, $token), $rows, now()->addMinutes(self::KEEP));

        return redirect()->route('admin.products.import.preview', $token);
    }

    public function preview(Request $request, string $token): View|RedirectResponse
    {
        $rows = Cache::get($this->key($request, $token));
        if (! $rows) {
            return $this->expired();
        }
        $store = $this->currentStore($request);

        return view('admin.products.import-preview', [
            'token' => $token,
            'plan' => (new ProductImport($store, $rows))->plan(),
            'max' => $store->maxProducts(),
        ]);
    }

    public function apply(Request $request, string $token): RedirectResponse
    {
        // Retirée tout de suite : un double appui n'enregistre pas la liste deux fois.
        $rows = Cache::pull($this->key($request, $token));
        if (! $rows) {
            return $this->expired();
        }

        $done = (new ProductImport($this->currentStore($request), $rows))
            ->apply($request->boolean('visible'), $request->boolean('update'), $request->boolean('stock'));

        $n = fn (int $count, string $what) => $count.' produit'.($count > 1 ? 's' : '').' '.$what.($count > 1 ? 's' : '');
        $status = match (true) {
            $done['added'] && $done['updated'] => $n($done['added'], 'ajouté').', '.$n($done['updated'], 'modifié').'.',
            $done['added'] > 0 => $n($done['added'], 'ajouté').'.',
            $done['updated'] > 0 => $n($done['updated'], 'modifié').'.',
            default => 'Rien à enregistrer.',
        };

        return redirect()->route('admin.products.index', $done['added'] ? ['photo' => 'sans'] : [])
            ->with('status', $status.($done['added'] ? ' Ajoutez maintenant leurs photos : touchez un produit.' : ''));
    }

    public function template(): BinaryFileResponse
    {
        return $this->download(null, 'modele-produits.xlsx');
    }

    public function export(Request $request): BinaryFileResponse
    {
        $store = $this->currentStore($request);

        return $this->download($store, 'produits-'.$store->slug.'-'.Period::today().'.xlsx');
    }

    private function download(?Store $store, string $name): BinaryFileResponse
    {
        $path = tempnam(sys_get_temp_dir(), 'liste');
        ProductSheet::write($path, $store);

        return response()->download($path, $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend();
    }

    private function expired(): RedirectResponse
    {
        return redirect()->route('admin.products.import')->with('status', 'Cette liste n\'attend plus : elle a déjà été enregistrée, ou elle date de plus d\'une heure.');
    }

    /** La boutique fait partie de la clé : une adresse copiée n'ouvre rien ailleurs. */
    private function key(Request $request, string $token): string
    {
        return 'import:'.$this->currentStore($request)->id.':'.$token;
    }

    private function currentStore(Request $request): Store
    {
        return $request->attributes->get('store');
    }
}
