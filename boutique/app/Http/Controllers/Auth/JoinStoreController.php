<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\StoreMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * L'employé ouvre le lien reçu sur WhatsApp. Nouveau numéro : il choisit son mot de passe.
 * Numéro qui a déjà un compte : le lien ne suffit pas, il faut le mot de passe de ce compte.
 */
class JoinStoreController extends Controller
{
    /** Ouvrir le lien ne l'use pas : WhatsApp le visite déjà pour faire l'aperçu. */
    public function show(string $token): View
    {
        $member = StoreMember::findByInvite($token);
        $user = $member ? User::where('phone', $member->phone)->first() : null;

        return view('auth.join', [
            'token' => $token,
            'member' => $member && $this->isOpen($member) ? $member : null,
            'user' => $user,
            'blocked' => $user ? $this->blocked($user) : null,
            // Le patron qui essaie le lien sur son propre téléphone ne doit pas perdre sa session.
            'otherAccount' => Auth::check() && $member && Auth::user()->phone !== $member->phone,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $member = StoreMember::findByInvite($token);
        if (! $member || ! $this->isOpen($member) || (Auth::check() && Auth::user()->phone !== $member->phone)) {
            return redirect()->route('staff.join', $token);
        }
        $user = User::where('phone', $member->phone)->first();
        $new = ! $user;

        $data = $request->validate([
            'name' => [$new ? 'required' : 'nullable', 'string', 'max:120'],
            'password' => $new ? ['required', 'string', 'min:8', 'confirmed'] : ['required', 'string'],
        ], [
            'name.required' => 'Indiquez votre nom.',
            'password.required' => $new ? 'Choisissez un mot de passe.' : 'Entrez le mot de passe de votre compte.',
            'password.min' => 'Au moins 8 caractères.',
            'password.confirmed' => 'Les deux mots de passe ne sont pas identiques.',
        ]);

        if ($user) {
            if ($reason = $this->blocked($user)) {
                throw ValidationException::withMessages(['password' => $reason]);
            }
            if (! Hash::check($data['password'], $user->password)) {
                throw ValidationException::withMessages(['password' => 'Mot de passe incorrect.']);
            }
        }

        $user = DB::transaction(function () use ($member, $user, $new, $data) {
            // Deux appuis en même temps : le second trouve l'invitation déjà utilisée.
            $locked = StoreMember::whereKey($member->id)->whereNull('user_id')->lockForUpdate()->first();
            if (! $locked) {
                return null;
            }
            $user ??= User::create(['name' => $data['name'], 'phone' => $locked->phone, 'password' => $data['password']]);
            $locked->forceFill([
                'user_id' => $user->id, 'name' => $user->name, 'created_account' => $new,
                'joined_at' => now(), 'invite_hash' => null, 'invite_expires_at' => null,
            ])->save();

            return $user;
        });
        if (! $user) {
            return redirect()->route('staff.join', $token);
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->route('admin.home')->with('status', 'Bienvenue ! Vous travaillez maintenant sur la boutique '.$member->store->name.'.');
    }

    private function isOpen(StoreMember $member): bool
    {
        return $member->store->canHaveStaff() && ! $member->store->isSuspended();
    }

    private function blocked(User $user): ?string
    {
        return match (true) {
            $user->store()->exists() => 'Ce numéro a déjà sa propre boutique Wanllan. Demandez une invitation pour un autre numéro.',
            $user->membership()->exists() => 'Ce compte travaille déjà pour une autre boutique. Quittez-la d\'abord, dans « Compte ».',
            default => null,
        };
    }
}
