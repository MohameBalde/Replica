<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryMethod;
use App\Models\Store;
use App\Support\DeliverySlots;
use App\Support\OpeningHours;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * S18 : modes de livraison. Frais, minimum de commande, et la case
 * « paiement à la livraison possible » par mode (ex. Conakry oui, Kankan non).
 */
class DeliverySettingsController extends Controller
{
    /** Suggestions pour aller vite : communes de Conakry et grandes villes. */
    public const SUGGESTIONS = ['Kaloum', 'Dixinn', 'Matam', 'Ratoma', 'Matoto', 'Kankan', 'Labé', 'Nzérékoré', 'Kindia', 'Boké'];

    public function index(Request $request): View
    {
        $store = $this->currentStore($request);
        $methods = $store->deliveryMethods()->get();
        $used = $methods->pluck('name')->map(fn ($n) => mb_strtolower($n));

        return view('admin.settings.delivery', [
            'methods' => $methods,
            'slots' => $store->deliverySlots(),
            'cod' => $store->cashOnDelivery(),
            'suggestions' => collect(self::SUGGESTIONS)->reject(fn ($s) => $used->contains(fn ($u) => str_contains($u, mb_strtolower($s))))->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = $this->currentStore($request);
        $data = $this->validated($request);
        $data['position'] = (int) $store->deliveryMethods()->max('position') + 1;
        $store->deliveryMethods()->create($data);

        return back()->with('status', '« '.$data['name'].' » ajouté.');
    }

    public function update(Request $request, int $method): RedirectResponse
    {
        $store = $this->currentStore($request);
        $model = $store->deliveryMethods()->findOrFail($method);
        $data = $this->validated($request);

        if (! $data['is_active'] && $model->is_active && $store->deliveryMethods()->where('is_active', true)->count() <= 1) {
            return back()->withErrors(['delivery' => 'Gardez au moins un mode de livraison actif, sinon personne ne peut commander.']);
        }

        $model->update($data);

        return back()->with('status', '« '.$model->name.' » enregistré.');
    }

    /** Jour et heure au choix du client : jours, créneaux, délai avant le créneau. */
    public function updateSlots(Request $request): RedirectResponse
    {
        $store = $this->currentStore($request);
        if (! $request->boolean('use_slots')) {
            $store->update(['delivery_slots' => null]);

            return back()->with('status', 'Le client ne choisit plus le jour ni l\'heure.');
        }

        $data = $request->validate([
            'days' => ['required', 'array'],
            'days.*' => ['integer', Rule::in(array_keys(OpeningHours::DAYS))],
            'slots' => ['required', 'array', 'max:'.DeliverySlots::MAX],
            'slots.*.from' => ['nullable', 'date_format:H:i'],
            'slots.*.to' => ['nullable', 'date_format:H:i'],
            'notice' => ['required', Rule::in(array_keys(DeliverySlots::NOTICES))],
        ], [
            'days.required' => 'Cochez au moins un jour.',
            'slots.*.from.date_format' => 'Heure à écrire comme 09:00.',
            'slots.*.to.date_format' => 'Heure à écrire comme 12:00.',
        ]);

        $slots = collect($data['slots'])->filter(fn ($s) => filled($s['from'] ?? null) || filled($s['to'] ?? null))
            ->map(function ($s, $i) {
                $slot = ['from' => $s['from'] ?? null, 'to' => DeliverySlots::closing($s['to'] ?? null)];
                if (! $slot['from'] || ! $slot['to'] || $slot['to'] <= $slot['from']) {
                    throw ValidationException::withMessages(["slots.$i" => 'Créneau '.($i + 1).' : l\'heure de fin doit venir après l\'heure de début.']);
                }

                return $slot;
            })->unique()->sortBy(fn ($s) => $s['from'].$s['to'])->values();
        if ($slots->isEmpty()) {
            throw ValidationException::withMessages(['slots' => 'Ajoutez au moins un créneau, par exemple de 09:00 à 12:00.']);
        }

        $store->update(['delivery_slots' => [
            'days' => collect($data['days'])->map(fn ($d) => (int) $d)->unique()->sort()->values()->all(),
            'slots' => $slots->all(),
            'notice' => (int) $data['notice'],
            'required' => $request->boolean('slots_required'),
        ]]);

        return back()->with('status', 'Jours et créneaux enregistrés.');
    }

    private function validated(Request $request): array
    {
        $digits = fn ($v) => ($c = preg_replace('/\D+/', '', (string) $v)) === '' ? '0' : $c;
        $request->merge(['fee' => $digits($request->input('fee')), 'min_order' => $digits($request->input('min_order'))]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'type' => ['required', Rule::in([DeliveryMethod::DELIVERY, DeliveryMethod::PICKUP])],
            'fee' => ['required', 'integer', 'min:0', 'max:100000000'],
            'min_order' => ['required', 'integer', 'min:0', 'max:10000000000'],
        ], ['name.required' => 'Donnez un nom, ex. « Livraison Ratoma ».']);

        return $data + [
            'allows_cash_on_delivery' => $request->boolean('allows_cash_on_delivery'),
            // Case décochée = champ absent = désactivé (le formulaire d'ajout envoie is_active=1).
            'is_active' => $request->boolean('is_active'),
            // Case montrée seulement quand la boutique propose des créneaux.
        ] + ($request->has('slot_shown') ? ['allows_slot' => $request->boolean('allows_slot')] : []);
    }

    private function currentStore(Request $request): Store
    {
        return $request->attributes->get('store');
    }
}
