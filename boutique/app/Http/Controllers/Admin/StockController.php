<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Variant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Le stock d'un produit, sans toucher au prix ni à la fiche : la page de l'employé. */
class StockController extends Controller
{
    public function edit(Request $request, int $product): View
    {
        $model = $this->find($request, $product);

        return view('admin.products.stock', ['product' => $model, 'movements' => StockMovement::latestFor($model)]);
    }

    public function update(Request $request, int $product): RedirectResponse
    {
        $model = $this->find($request, $product);
        $data = $request->validate([
            'stock' => ['required', 'array'],
            'stock.*' => ['required', 'integer', 'min:0', 'max:1000000'],
            'before' => ['required', 'array'],
            'before.*' => ['required', 'integer', 'min:0'],
        ], ['stock.*.*' => 'Entrez un nombre, 0 ou plus.']);

        $changed = 0;
        foreach ($model->variants as $variant) {
            if (! $model->track_stock || ! isset($data['stock'][$variant->id], $data['before'][$variant->id])) {
                continue;
            }
            // On applique la différence, pas le nombre : une commande arrivée pendant la saisie reste décomptée.
            $delta = (int) $data['stock'][$variant->id] - (int) $data['before'][$variant->id];
            if ($delta === 0) {
                continue;
            }
            DB::transaction(function () use ($variant, $model, $delta, $request, &$changed) {
                $locked = Variant::whereKey($variant->id)->whereNotNull('stock')->lockForUpdate()->first();
                $delta = $locked ? max($delta, -$locked->stock) : 0;
                if ($delta === 0) {
                    return;
                }
                $locked->update(['stock' => $locked->stock + $delta]);
                StockMovement::create([
                    'store_id' => $model->store_id, 'variant_id' => $variant->id,
                    'delta' => $delta, 'reason' => 'adjust', 'author' => $request->user()->name,
                ]);
                $changed++;
            });
        }

        return redirect()->route('admin.products.stock', $model->id)->with('status', $changed ? 'Stock mis à jour.' : 'Aucun changement.');
    }

    private function find(Request $request, int $product): Product
    {
        return $request->attributes->get('store')->products()->with('variants', 'firstImage')->findOrFail($product);
    }
}
