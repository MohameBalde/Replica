<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\PushNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Fiche course du livreur, ouverte depuis le lien que le commerçant lui envoie.
 * Sans compte : celui qui a le lien voit le client à livrer. Le lien s'éteint donc
 * dès que la commande est livrée ou annulée, et au plus tard après COURIER_DAYS jours.
 */
class CourierController extends Controller
{
    public function show(string $token): Response
    {
        $order = $this->find($token);
        $order->load('items', 'store');

        return response()->view('shop.courier', ['order' => $order, 'store' => $order->store, 'open' => $order->courierLinkIsValid()])
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'no-store, private']);
    }

    /** Le livreur a remis le colis. L'argent, lui, reste à confirmer par le commerçant. */
    public function delivered(string $token): RedirectResponse
    {
        $order = $this->find($token);
        if ($order->courierLinkIsValid()) {
            $order->forceFill([
                'fulfillment_status' => 'fulfilled', 'delivered_at' => now(),
                'courier_issue' => null, 'courier_issue_at' => null,
            ])->save();
            defer(fn () => app(PushNotifier::class)->delivered($order));
        }

        return redirect()->route('courier.show', $token);
    }

    public function issue(Request $request, string $token): RedirectResponse
    {
        $order = $this->find($token);
        $data = $request->validate(
            ['issue' => ['required', Rule::in(array_keys(Order::COURIER_ISSUES))]],
            ['issue.*' => 'Choisissez ce qui s\'est passé.'],
        );
        if ($order->courierLinkIsValid()) {
            $order->forceFill(['courier_issue' => $data['issue'], 'courier_issue_at' => now()])->save();
            defer(fn () => app(PushNotifier::class)->deliveryIssue($order));

            return redirect()->route('courier.show', $token)->with('status', 'La boutique est prévenue. Appelez-la si c\'est urgent.');
        }

        return redirect()->route('courier.show', $token);
    }

    private function find(string $token): Order
    {
        return Order::where('courier_token', $token)->firstOrFail();
    }
}
