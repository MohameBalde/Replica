<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\PaymentProof;
use App\Rules\Photo;
use App\Services\ImageProcessor;
use App\Services\PushNotifier;
use App\Services\WhatsAppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class InvoiceController extends Controller
{
    public const MAX_PROOFS = 3;

    /** S05 + S07 : facture, instructions de paiement, preuve, bouton WhatsApp. */
    public function show(Order $order): View
    {
        $order->load('items', 'store', 'paymentMethod', 'review')->loadCount('paymentProofs');

        return view('shop.invoice', [
            'order' => $order,
            'store' => $order->store,
        ]);
    }

    /** S05 : le client envoie la capture de son paiement mobile money. */
    public function storeProof(Request $request, Order $order, ImageProcessor $images): RedirectResponse
    {
        abort_if($order->isCancelled() || $order->isCashOnDelivery(), 403);

        if ($order->paymentProofs()->count() >= self::MAX_PROOFS) {
            return back()->withErrors(['proof' => 'Vous avez déjà envoyé plusieurs captures. Contactez la boutique sur WhatsApp.']);
        }

        $mobileMoney = in_array($order->payment_method_type, PaymentMethod::MOBILE_MONEY, true);
        // Même écriture partout (majuscules, sans espace) : c'est ce qui permet de repérer un n° déjà utilisé.
        $request->merge(['reference' => mb_strtoupper(preg_replace('/\s+/u', '', (string) $request->input('reference'))) ?: null]);

        $data = $request->validate([
            'proof' => ['required', ...Photo::rules()],
            'reference' => $mobileMoney
                ? ['bail', 'required', 'string', 'min:6', 'max:60', 'regex:/^[A-Z0-9][A-Z0-9.\-\/_]*$/', 'regex:/\d/', 'not_regex:/^(\+?224)?6\d{8}$/']
                : ['nullable', 'string', 'max:60'],
        ], [
            'reference.required' => 'Recopiez le n° de transaction écrit dans le SMS de '.$order->paymentLabel().'.',
            'reference.not_regex' => 'C\'est un numéro de téléphone. Recopiez le n° de transaction écrit dans le SMS de '.$order->paymentLabel().'.',
            'reference.*' => 'Ce n° de transaction n\'a pas la bonne forme. Recopiez-le exactement comme dans le SMS.',
            'proof.required' => 'Ajoutez la capture de votre paiement.',
            'proof.mimes' => 'Image en JPG, PNG ou WebP seulement.',
            'proof.max' => 'Image trop lourde (8 Mo maximum).',
        ]);

        try {
            $path = $images->storeSingle($request->file('proof'), 'proofs/'.$order->store_id, PaymentProof::DISK, 1600);
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['proof' => 'Cette image est illisible. Essayez-en une autre.']);
        }
        $order->paymentProofs()->create(['path' => $path, 'reference' => $data['reference'] ?? null]);

        if ($order->payment_status === 'unpaid') {
            $order->update(['payment_status' => 'confirming']);
        }
        defer(fn () => app(PushNotifier::class)->paymentToVerify($order, $data['reference'] ?? null));

        return back()->with('status', 'Capture reçue. La boutique va vérifier votre paiement.');
    }

    /** S06 : note l'envoi et ouvre WhatsApp avec le message prérempli. */
    public function whatsapp(Order $order): RedirectResponse
    {
        $order->load('store');

        if (! $order->whatsapp_sent_at) {
            $order->forceFill(['whatsapp_sent_at' => now()])->save();
        }

        return redirect()->away(WhatsAppMessage::url($order->store->whatsapp_number, WhatsAppMessage::forOrder($order)));
    }
}
