<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AiUnavailable;
use App\Http\Controllers\Controller;
use App\Services\ImageProcessor;
use App\Services\ProductWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/** « Écrire ma fiche avec l'IA » (formule Pro) : propose des textes, n'enregistre rien. */
class ProductWriterController extends Controller
{
    public function __invoke(Request $request, ProductWriter $writer, ImageProcessor $images): JsonResponse
    {
        $store = $request->attributes->get('store');
        abort_unless($store->canUseAi(), 403);

        $data = $request->validate([
            'photo' => ['required_without:product', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
            'product' => ['nullable', 'integer'],
            'name' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
        ], [
            'photo.required_without' => 'Choisissez d\'abord une photo du produit.',
            'photo.*' => 'Photo en JPG, PNG ou WebP, 8 Mo maximum.',
        ]);

        $source = $request->file('photo');
        if (! $source) {
            $path = $store->products()->findOrFail($data['product'])->images()->orderBy('position')->first()?->path;
            $source = $path ? Storage::disk('public')->get($path) : null;
        }
        try {
            $jpeg = $images->jpeg($source ?? '');
        } catch (RuntimeException) {
            return response()->json(['message' => $source ? 'Cette photo est illisible. Essayez-en une autre.' : 'Choisissez d\'abord une photo du produit.'], 422);
        }

        $notes = collect(['Nom' => $data['name'] ?? null, 'Catégorie' => $data['category'] ?? null, 'Description' => $data['description'] ?? null])
            ->filter()->map(fn ($value, $label) => "$label : $value")->implode("\n");

        try {
            $text = $writer->write($store, $jpeg, $notes);
        } catch (AiUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($text + ['remaining' => ProductWriter::remaining($store)]);
    }
}
