<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PromoCode;
use App\Models\Store;
use App\Support\Period;
use App\Support\Plans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Codes promo : créer, partager, arrêter. Compris dans les formules Commerçant et Pro. */
class PromoCodeController extends Controller
{
    public const MAX_CODES = 50;

    public function index(Request $request): View
    {
        $store = $this->currentStore($request);

        return view('admin.settings.promos', [
            'store' => $store,
            'allowed' => $store->canUsePromos(),
            'plan' => Plans::get(Plans::MERCHANT),
            'codes' => $store->promoCodes()->latest('id')->get(),
            'sales' => $store->orders()->counted()->whereNotNull('promo_code')
                ->selectRaw('promo_code, SUM(total) AS amount')->groupBy('promo_code')->pluck('amount', 'promo_code'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = $this->currentStore($request);
        abort_unless($store->canUsePromos(), 403);

        $digits = fn ($v) => is_string($v) ? preg_replace('/\D+/', '', $v) : $v;
        $request->merge([
            'code' => PromoCode::normalize($request->input('code')),
            'value' => $digits($request->input('value')), 'min_order' => $digits($request->input('min_order')) ?: null,
        ]);
        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:20', 'regex:/^[A-Z0-9]+$/', Rule::unique('promo_codes', 'code')->where('store_id', $store->id)],
            'type' => ['required', Rule::in([PromoCode::PERCENT, PromoCode::AMOUNT])],
            'value' => ['required', 'integer', 'min:1', $request->input('type') === PromoCode::PERCENT ? 'max:90' : 'max:50000000'],
            'min_order' => [$request->input('type') === PromoCode::AMOUNT ? 'required' : 'nullable', 'integer', 'max:1000000000',
                ...($request->input('type') === PromoCode::AMOUNT ? ['gt:value'] : [])],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.Period::today()],
        ], [
            'code.required' => 'Choisissez un code, par exemple TABASKI10.',
            'code.unique' => 'Vous avez déjà ce code.',
            'code.*' => 'Un code a 3 à 20 lettres ou chiffres, sans accent, par exemple TABASKI10.',
            'value.max' => $request->input('type') === PromoCode::PERCENT ? 'La remise va jusqu\'à 90 %.' : 'Cette remise est trop grande.',
            'value.*' => 'Indiquez la remise.',
            'min_order.max' => 'Ce minimum d\'achat est trop grand.',
            'min_order.*' => 'Avec une remise en GNF, fixez un minimum d\'achat plus grand que la remise.',
            'max_uses.*' => 'Indiquez un nombre de commandes, ou laissez vide.',
            'expires_on.*' => 'Choisissez une date à partir d\'aujourd\'hui, ou laissez vide.',
        ]);
        if ($store->promoCodes()->count() >= self::MAX_CODES) {
            return back()->withErrors(['code' => 'Vous avez déjà '.self::MAX_CODES.' codes. Supprimez-en un qui n\'a jamais servi.'])->withInput();
        }

        $code = $store->promoCodes()->create(['min_order' => (int) ($data['min_order'] ?? 0), 'once_per_customer' => $request->boolean('once_per_customer')] + $data);

        return redirect()->route('admin.promos.index')->with('status', 'Code '.$code->code.' créé. Partagez-le à vos clients.');
    }

    public function toggle(Request $request, int $promo): RedirectResponse
    {
        $code = $this->currentStore($request)->promoCodes()->findOrFail($promo);
        $code->update(['is_active' => ! $code->is_active]);

        return back()->with('status', 'Code '.$code->code.($code->is_active ? ' remis en marche.' : ' arrêté.'));
    }

    /** Un code déjà utilisé reste dans l'historique : on l'arrête, on ne le supprime pas. */
    public function destroy(Request $request, int $promo): RedirectResponse
    {
        $code = $this->currentStore($request)->promoCodes()->findOrFail($promo);
        if ($code->uses > 0 || $code->store->orders()->where('promo_code', $code->code)->exists()) {
            return back()->withErrors(['code' => 'Ce code a déjà servi : arrêtez-le au lieu de le supprimer.']);
        }
        $code->delete();

        return back()->with('status', 'Code '.$code->code.' supprimé.');
    }

    private function currentStore(Request $request): Store
    {
        return $request->attributes->get('store');
    }
}
