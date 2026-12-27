<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\ImageProcessor;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** S20 : infos, logo et couverture de la boutique, interrupteur ouvert / fermé. */
class StoreSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.settings.store', [
            'store' => $this->currentStore($request),
            'cities' => StoreSetupController::CITIES,
        ]);
    }

    public function update(Request $request, ImageProcessor $images): RedirectResponse
    {
        $store = $this->currentStore($request);
        $request->merge(['whatsapp_number' => Phone::normalize($request->input('whatsapp_number')) ?? $request->input('whatsapp_number')]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'whatsapp_number' => ['required', 'regex:/^2246\d{8}$/'],
            'city' => ['required', Rule::in(StoreSetupController::CITIES)],
            'logo' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
            'cover' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192'],
        ], [
            'whatsapp_number.regex' => 'Entrez un numéro WhatsApp guinéen valable.',
            '*.image' => 'Ce fichier n\'est pas une photo.',
            '*.mimes' => 'Photo en JPG, PNG ou WebP seulement.',
            '*.uploaded' => 'La photo n\'est pas arrivée. Vérifiez votre connexion et réessayez.',
            'logo.max' => 'Logo trop lourd (8 Mo maximum).',
            'cover.max' => 'Photo trop lourde (8 Mo maximum).',
        ]);

        $this->updateImage($request, $store, 'logo', fn ($file, $dir) => $images->storeLogo($file, $dir));
        $this->updateImage($request, $store, 'cover', fn ($file, $dir) => $images->storeCover($file, $dir));
        $store->update(Arr::except($data, ['logo', 'cover']) + ['is_open' => $request->boolean('is_open')]);

        return back()->with('status', $store->is_open ? 'Boutique enregistrée.' : 'Boutique enregistrée. Elle est fermée : les clients voient les produits mais ne peuvent pas commander.');
    }

    /**
     * Interrupteur rapide. Avec is_open, le bouton dit l'état voulu : un double appui
     * ou une page restée ouverte ne referme pas la boutique qu'on vient d'ouvrir.
     */
    public function toggle(Request $request): RedirectResponse
    {
        $store = $this->currentStore($request);
        $store->update(['is_open' => $request->has('is_open') ? $request->boolean('is_open') : ! $store->is_open]);

        return back()->with('status', $store->is_open ? 'Boutique ouverte : vous recevez des commandes.' : 'Boutique fermée : plus de nouvelles commandes.');
    }

    /** Nouvelle image : elle remplace l'ancienne. Case « Retirer » : l'ancienne part, sauf si une nouvelle arrive. */
    private function updateImage(Request $request, Store $store, string $field, callable $save): void
    {
        $column = $field.'_path';
        $old = $store->{$column};

        if ($request->hasFile($field)) {
            try {
                $path = $save($request->file($field), 'stores/'.$store->id.'/brand');
            } catch (\RuntimeException) {
                throw ValidationException::withMessages([$field => 'Cette photo est illisible. Essayez-en une autre.']);
            }
        } elseif ($request->boolean('remove_'.$field)) {
            $path = null;
        } else {
            return;
        }

        $store->forceFill([$column => $path])->save();
        if ($old) {
            Storage::disk('public')->delete([$old, ImageProcessor::previewPath($old)]);
        }
    }

    private function currentStore(Request $request): Store
    {
        return $request->attributes->get('store');
    }
}
