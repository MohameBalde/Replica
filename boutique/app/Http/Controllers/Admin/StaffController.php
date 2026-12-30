<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Store;
use App\Models\StoreMember;
use App\Models\User;
use App\Services\WhatsAppMessage;
use App\Support\Phone;
use App\Support\Plans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Réglages > Employés (formule Pro) : le patron invite, règle les droits et retire l'accès.
 * Le lien part sur WhatsApp ; l'employé choisit son mot de passe, que le patron ne connaît jamais.
 */
class StaffController extends Controller
{
    public function index(Request $request): View
    {
        $store = $this->currentStore($request);

        return view('admin.staff.index', [
            'members' => $store->members()->with('user')->orderBy('name')->get(),
            'allowed' => $store->canHaveStaff(),
            'max' => Plans::get(Plans::PRO)['max_staff'],
            'plan' => Plans::get(Plans::PRO),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $store = $this->currentStore($request);
        abort_unless($store->canHaveStaff(), 403);
        $request->merge([
            'name' => is_string($request->input('name')) ? Str::squish($request->input('name')) : $request->input('name'),
            'phone' => Phone::normalize($request->input('phone')) ?? $request->input('phone'),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'regex:/^2246\d{8}$/', Rule::notIn([$request->user()->phone]), Rule::unique('store_members', 'phone')->where('store_id', $store->id)],
            'can_edit_products' => ['nullable', 'boolean'],
        ], [
            'name.required' => 'Indiquez le nom de l\'employé.',
            'phone.required' => 'Indiquez son numéro WhatsApp.',
            'phone.regex' => 'Entrez un numéro guinéen valable, par exemple 620 00 00 00.',
            'phone.not_in' => 'C\'est votre propre numéro. Entrez celui de votre employé.',
            'phone.unique' => 'Ce numéro est déjà dans votre liste.',
        ]);
        if ($store->members()->count() >= $store->maxStaff()) {
            throw ValidationException::withMessages(['phone' => 'Vous avez déjà '.$store->maxStaff().' employés, le maximum de la formule Pro.']);
        }
        if (User::where('phone', $data['phone'])->whereHas('store')->exists()) {
            throw ValidationException::withMessages(['phone' => 'Ce numéro a déjà sa propre boutique Wanllan. Demandez un autre numéro à votre employé.']);
        }

        $member = $store->members()->create(['can_edit_products' => $request->boolean('can_edit_products')] + $data);

        return $this->withInvite($member, $store);
    }

    /** Nouveau lien : invitation si l'employé n'est pas encore venu, sinon nouveau mot de passe. */
    public function link(Request $request, int $member): RedirectResponse
    {
        $store = $this->currentStore($request);
        abort_unless($store->canHaveStaff(), 403);
        $member = $store->members()->with('user')->findOrFail($member);

        if (! $member->hasJoined()) {
            return $this->withInvite($member, $store);
        }
        if (! $member->passwordCanBeReset()) {
            return back()->withErrors(['staff' => 'Ce compte existait avant votre invitation : '.$member->name.' doit utiliser « Mot de passe oublié » sur la page de connexion.']);
        }

        return redirect()->route('admin.staff.index')
            ->with('status', 'Lien créé, valable 1 heure. Envoyez-le à '.$member->name.' sur WhatsApp.')
            ->with('staff_link', ['name' => $member->name, 'url' => WhatsAppMessage::url($member->phone, WhatsAppMessage::staffPassword($member, $store, $member->user->createPasswordResetUrl()))]);
    }

    public function update(Request $request, int $member): RedirectResponse
    {
        $member = $this->currentStore($request)->members()->findOrFail($member);
        $member->update(['can_edit_products' => $request->boolean('can_edit_products')]);

        return redirect()->route('admin.staff.index')->with('status', $member->name.($member->can_edit_products ? ' peut maintenant modifier les produits et les prix.' : ' ne peut plus modifier les produits ni les prix.'));
    }

    public function destroy(Request $request, int $member): RedirectResponse
    {
        $member = $this->currentStore($request)->members()->findOrFail($member);
        $member->remove();

        return redirect()->route('admin.staff.index')->with('status', $member->name.' n\'a plus accès à votre boutique.');
    }

    /** « Mon compte » de l'employé : qui il est, ce qu'il peut faire, partir, se déconnecter. */
    public function me(Request $request): View|RedirectResponse
    {
        return $request->attributes->get('member')
            ? view('admin.staff.me', ['member' => $request->attributes->get('member')])
            : redirect()->route('admin.settings.store');
    }

    public function leave(Request $request): RedirectResponse
    {
        $member = $request->attributes->get('member') ?? abort(404);
        $name = $this->currentStore($request)->name;

        // Déconnexion d'abord : elle réenregistre l'utilisateur, ce qui le recréerait s'il était déjà supprimé.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $member->remove();

        return redirect()->route('login')->with('status', 'Vous ne travaillez plus sur la boutique '.$name.'.');
    }

    private function withInvite(StoreMember $member, Store $store): RedirectResponse
    {
        return redirect()->route('admin.staff.index')
            ->with('status', 'Invitation prête. Envoyez-la à '.$member->name.' sur WhatsApp.')
            ->with('staff_link', ['name' => $member->name, 'url' => WhatsAppMessage::url($member->phone, WhatsAppMessage::staffInvite($member, $store, $member->createInviteUrl()))]);
    }

    private function currentStore(Request $request): Store
    {
        return $request->attributes->get('store');
    }
}
