<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Services\Cart;
use App\Services\OrderPlacer;
use App\Services\PaymentOptions;
use App\Services\Promo;
use App\Services\PushNotifier;
use App\Services\SourceTracker;
use App\Support\Phone;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CheckoutController extends Controller
{
    /** S04 : informations, livraison, paiement. */
    public function show(Store $store): View|RedirectResponse
    {
        $cart = new Cart($store);
        $lines = $cart->lines();
        if ($lines->isEmpty()) {
            return redirect()->route('shop.cart', $store);
        }

        $subtotal = (int) $lines->sum('line_total');
        $promo = Promo::forCart($store, $subtotal);
        $discount = $promo['discount'] ?? 0;
        $deliveryMethods = $store->deliveryMethods()->where('is_active', true)->get();

        // Pour chaque mode de livraison : les moyens de paiement permis et la raison
        // d'un éventuel refus du paiement à la livraison. Alpine s'en sert pour
        // masquer les options ; le serveur revérifie de toute façon.
        $cod = $store->cashOnDelivery();
        $options = $deliveryMethods->mapWithKeys(function ($d) use ($store, $subtotal, $discount, $cod) {
            $total = $subtotal - $discount + $d->fee;

            return [$d->id => [
                'fee' => $d->fee,
                'total' => $total,
                'payments' => PaymentOptions::available($store, $d, $total)->pluck('id')->all(),
                'codNote' => $cod && $cod->is_active ? PaymentOptions::cashOnDeliveryRefusal($store, $cod, $d, $total) : null,
                'needsAddress' => $d->needsAddress(),
                'slot' => $d->allows_slot,
                'minOrder' => $d->min_order,
            ]];
        });

        $paymentMethods = $store->paymentMethods()->where('is_active', true)->get()->filter->isComplete()->values();

        $closed = $store->closedNotice();
        $slots = $deliveryMethods->contains('allows_slot', true) ? $store->deliverySlots()->options(CarbonImmutable::now()) : [];

        return view('shop.checkout', compact('slots', 'store', 'lines', 'subtotal', 'deliveryMethods', 'paymentMethods', 'options', 'closed', 'promo', 'discount'));
    }

    public function store(Request $request, Store $store, OrderPlacer $placer): RedirectResponse
    {
        $request->merge(['phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone')]);
        // Espaces, retours à la ligne et espaces insécables regroupés : ces textes partent dans des messages WhatsApp.
        $request->merge(collect($request->only('name', 'address'))->map(fn ($v) => is_string($v) ? Str::squish($v) : $v)->all());
        if (is_array($request->input('answers'))) {
            $request->merge(['answers' => array_map(fn ($v) => is_string($v) ? Str::squish($v) : $v, $request->input('answers'))]);
        }

        // Questions de la boutique (ex. point de repère) : obligatoires si le commerçant l'a choisi.
        $questions = $store->checkoutQuestions();
        $rules = ['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:255']];
        $messages = [];
        foreach ($questions as $i => $q) {
            if ($q['required']) {
                $rules["answers.$i"] = ['required', 'string', 'max:255'];
                $messages["answers.$i.required"] = 'Répondez à « '.$q['label'].' ».';
            }
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^2246\d{8}$/'],
            'delivery_method_id' => ['required', 'integer'],
            'payment_method_id' => ['required', 'integer'],
            'address' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:500'],
            'promo_code' => ['nullable', 'string', 'max:20'],
            'slot' => ['nullable', 'string', 'max:30'],
        ] + $rules, [
            'name.required' => 'Indiquez votre nom.',
            'phone.required' => 'Indiquez votre numéro WhatsApp.',
            'phone.regex' => 'Entrez un numéro guinéen valable, par exemple 620 00 00 00.',
            'delivery_method_id.required' => 'Choisissez un mode de livraison.',
            'payment_method_id.required' => 'Choisissez un moyen de paiement.',
            'answers.*.max' => 'Réponse trop longue (255 caractères au plus).',
        ] + $messages);

        if ($closed = $store->closedNotice()) {
            return back()->withErrors(['cart' => $closed])->withInput();
        }

        // Chaque réponse arrive avec le libellé de sa question : si le commerçant a changé
        // ses questions pendant que le client remplissait, on ne range rien sous la mauvaise.
        $askedLabels = (array) $request->input('answers_q', []);
        foreach ($questions as $i => $q) {
            if (($askedLabels[$i] ?? null) !== $q['label']) {
                return back()->withErrors(['cart' => 'Les questions de la boutique ont changé : vérifiez vos réponses puis validez à nouveau.'])->withInput();
            }
        }

        // Réponses copiées sur la commande avec leur question : elles restent lisibles si la question change.
        $data['answers'] = collect($questions)
            ->map(fn ($q, $i) => ['q' => $q['label'], 'a' => trim((string) ($data['answers'][$i] ?? ''))])
            ->filter(fn ($qa) => $qa['a'] !== '')->values()->all();

        $cart = new Cart($store);
        $source = SourceTracker::current($store);
        $order = $placer->place($store, $cart, $data, $source['source'], $source['campaign']);
        $cart->clear();
        Promo::forget($store);

        // Alerte sur les appareils du commerçant, envoyée après la réponse : le client n'attend pas.
        defer(fn () => app(PushNotifier::class)->newOrder($order));

        return redirect()->route('invoice.show', $order)->with('just_ordered', true);
    }
}
