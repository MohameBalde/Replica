<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Avis des clients : lire, répondre, masquer un commentaire (la note reste comptée). */
class ReviewController extends Controller
{
    public function index(Request $request): View
    {
        $store = $this->currentStore($request);

        return view('admin.reviews', [
            'store' => $store,
            'rating' => $store->ratingSummary(),
            'reviews' => $store->reviews()->with('order:id,number')->latest('id')->paginate(20),
        ]);
    }

    public function reply(Request $request, int $review): RedirectResponse
    {
        $model = $this->currentStore($request)->reviews()->findOrFail($review);
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:500']], ['reply.max' => 'Réponse trop longue (500 caractères au plus).']);
        $model->update(['reply' => $data['reply'] ?? null]);

        return back()->with('status', $model->reply ? 'Réponse publiée.' : 'Réponse retirée.');
    }

    public function toggleComment(Request $request, int $review): RedirectResponse
    {
        $model = $this->currentStore($request)->reviews()->findOrFail($review);
        $model->update(['comment_hidden' => ! $model->comment_hidden]);

        return back()->with('status', $model->comment_hidden ? 'Commentaire masqué. La note reste comptée.' : 'Commentaire de nouveau visible.');
    }

    private function currentStore(Request $request): Store
    {
        return $request->attributes->get('store');
    }
}
