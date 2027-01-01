<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\AiUnavailable;
use App\Http\Controllers\Controller;
use App\Rules\Photo;
use App\Services\ImageProcessor;
use App\Services\ProductWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** « Remplir ma fiche avec l'IA » (formule Pro) : propose des textes, n'enregistre rien. */
class ProductWriterController extends Controller
{
    public function __invoke(Request $request, ProductWriter $writer, ImageProcessor $images): JsonResponse
    {
        $store = $request->attributes->get('store');
        abort_unless($store->canUseAi(), 403);

        $data = $request->validate([
            'photos' => ['required', 'array', 'max:'.ProductWriter::MAX_PHOTOS],
            'photos.*' => Photo::rules(),
            'name' => ['nullable', 'string', 'max:150'],
            'category' => ['nullable', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:2000'],
            'previous' => ['nullable', 'string', 'max:1500'],
        ], [
            'photos.required' => 'Ajoutez d\'abord une photo du produit.',
            'photos.*.mimes' => 'Photo en JPG, PNG ou WebP seulement.',
            'photos.*.max' => 'Photo trop lourde (8 Mo maximum).',
        ]);

        try {
            $jpegs = array_map(fn ($photo) => $images->jpeg($photo), array_values($data['photos']));
        } catch (RuntimeException) {
            return response()->json(['message' => 'Cette photo est illisible. Essayez-en une autre.'], 422);
        }

        $notes = collect(['Nom' => $data['name'] ?? null, 'Catégorie' => $data['category'] ?? null, 'Description' => $data['description'] ?? null])
            ->filter()->map(fn ($value, $label) => "$label : $value")->implode("\n");

        try {
            $text = $writer->write($store, $jpegs, $notes, previous: $data['previous'] ?? '');
        } catch (AiUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($text + ['remaining' => ProductWriter::remaining($store)]);
    }
}
