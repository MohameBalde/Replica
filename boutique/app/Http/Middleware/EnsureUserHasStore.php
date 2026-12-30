<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Toutes les pages admin travaillent sur la boutique du commerçant connecté, ou sur celle
 * où il est employé : dans ce cas, seules les pages de StoreMember::ROUTES lui sont ouvertes.
 * Sans boutique, on l'envoie la créer. Boutique suspendue : un seul écran,
 * qui explique pourquoi et comment joindre le support.
 */
class EnsureUserHasStore
{
    public function handle(Request $request, Closure $next): Response
    {
        // Requête fraîche, pas la relation éventuellement mise en cache sur l'utilisateur.
        $store = $request->user()?->store()->first();
        $member = $store ? null : $request->user()?->membership()->with('store')->first();
        $store ??= $member?->store;

        if (! $store) {
            return redirect()->route('admin.store.create');
        }

        if ($store->isSuspended()) {
            return response()->view('admin.suspended', ['store' => $store, 'member' => $member], 403);
        }

        $request->attributes->set('store', $store);
        $request->attributes->set('member', $member);
        view()->share(['currentStore' => $store, 'currentMember' => $member]);

        if ($member) {
            $route = $request->route()->getName();
            if ($route !== 'admin.me.leave' && ! $store->canHaveStaff()) {
                return response()->view('admin.staff.closed', ['paused' => true], 403);
            }
            // Les liens vers un produit marchent pour tout le monde : sans le droit de le modifier, on arrive sur son stock.
            if ($route === 'admin.products.edit' && ! $member->allows($route)) {
                return redirect()->route('admin.products.stock', $request->route('product'));
            }
            if (! $member->allows($route)) {
                return response()->view('admin.staff.closed', ['paused' => false], 403);
            }
        }

        return $next($request);
    }
}
