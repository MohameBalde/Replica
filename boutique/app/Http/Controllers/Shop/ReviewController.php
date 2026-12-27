<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Review;
use App\Models\Store;
use App\Services\PushNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReviewController extends Controller
{
    /** Avis publics d'une boutique. */
    public function index(Store $store): View
    {
        return view('shop.reviews', [
            'store' => $store,
            'rating' => $store->ratingSummary(),
            'reviews' => $store->reviews()->with('order.items')->latest('id')->paginate(20),
        ]);
    }

    /** Le client note sa commande depuis sa page de commande ; il peut corriger son avis. */
    public function store(Request $request, Order $order): RedirectResponse
    {
        abort_unless($order->canBeReviewed(), 403);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:500'],
        ], ['rating.*' => 'Choisissez une note de 1 à 5.', 'comment.max' => 'Commentaire trop long (500 caractères au plus).']);

        $review = $order->review ?? new Review;
        $isNew = ! $review->exists;
        $review->fill(['rating' => $data['rating'], 'comment' => $data['comment'] ?? null, 'author' => Review::signature($order->customer_name)]);
        $review->store_id = $order->store_id;
        $review->order_id = $order->id;
        $review->save();

        if ($isNew) {
            defer(fn () => app(PushNotifier::class)->newReview($order, $review));
        }

        return redirect()->to(route('invoice.show', $order).'#avis')->with('status', 'Merci pour votre avis !');
    }
}
