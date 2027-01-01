<x-layouts.shop :store="$store" :title="'Commande #'.$order->number">
    <header class="px-4 pt-6 pb-2">
        <p class="flex items-center gap-2 text-sm font-semibold text-text-muted"><x-store-logo :store="$store" class="size-9 text-base" /> {{ $store->name }}</p>
        <h1 class="text-xl font-bold">Commande #{{ $order->number }}</h1>
        <div class="mt-2 flex flex-wrap gap-1.5">@include('admin.orders._badges')</div>
    </header>

    <x-flash />

    @if ($order->isCancelled())
        <p class="toast bg-danger-soft text-on-danger-soft">Cette commande a été annulée. Contactez la boutique pour toute question.</p>
    @else
        {{-- Étape suivante, selon le moyen de paiement --}}
        <section class="section">
            @php $manual = $order->source === \App\Models\Order::MANUAL; // saisie par la boutique : rien à envoyer @endphp
            @if ($order->isDelivered() && ($order->isCashOnDelivery() || $order->payment_status === 'paid'))
                <p class="text-lg font-bold">Merci pour votre commande !</p>
            @elseif ($order->isCashOnDelivery() && $order->payment_status === 'unpaid')
                <p class="text-lg font-bold">{{ $manual ? 'Votre commande' : 'Dernière étape : envoyez votre commande' }}</p>
                <p class="mt-1 text-text-muted">Vous paierez <strong class="text-text">{{ gnf($order->total) }}</strong> en espèces à la réception.</p>
            @elseif ($order->paymentMethod && $order->payment_status === 'unpaid')
                <p class="text-lg font-bold">Payez par {{ $order->paymentLabel() }}</p>
                <p class="mt-3 text-sm text-text-muted">Montant à envoyer</p>
                <p class="text-display font-bold">{{ gnf($order->total) }}</p>
                <p class="mt-3 text-sm text-text-muted">Au numéro</p>
                <p class="text-xl font-bold">{{ phone_display($order->paymentMethod->account_number) }}</p>
                @if ($order->paymentMethod->account_name)
                    <p class="text-sm text-text-muted">Nom affiché : {{ $order->paymentMethod->account_name }}</p>
                @endif
                <p class="mt-3 text-sm">Ensuite, ajoutez la capture de votre paiement ci-dessous{{ $manual ? '.' : ', puis envoyez la commande sur WhatsApp.' }}</p>
            @elseif ($order->payment_status === 'confirming')
                <p class="text-lg font-bold">Capture reçue 👍</p>
                <p class="mt-1 text-text-muted">{{ $store->name }} vérifie votre paiement de {{ gnf($order->total) }}.@unless ($manual) Envoyez la commande sur WhatsApp si ce n'est pas déjà fait.@endunless</p>
            @else
                <p class="text-lg font-bold">Merci pour votre commande !</p>
            @endif

            @if (! $order->isCashOnDelivery() && in_array($order->payment_status, ['unpaid', 'confirming'], true)
                && $order->payment_proofs_count < \App\Http\Controllers\Shop\InvoiceController::MAX_PROOFS)
                <form method="POST" action="{{ route('invoice.proof', $order) }}" enctype="multipart/form-data" class="mt-4 rounded-md bg-surface p-3" novalidate data-garder>
                    @csrf
                    <label class="label" for="proof">{{ $order->payment_proofs_count ? 'Envoyer une autre capture' : 'Capture de votre paiement' }}</label>
                    <input class="block w-full text-sm file:mr-3 file:min-h-tap file:rounded-md file:border file:border-border-input file:bg-bg file:px-3 file:font-semibold"
                           type="file" id="proof" name="proof" accept="image/jpeg,image/png,image/webp" required data-photo="proof-preview">
                    <img id="proof-preview" alt="Capture choisie" class="mt-3 hidden max-h-60 rounded-md border border-border">
                    <x-error-for name="proof" />
                    @php $mobileMoney = in_array($order->payment_method_type, \App\Models\PaymentMethod::MOBILE_MONEY, true); @endphp
                    <label class="label mt-3" for="reference">{{ $mobileMoney ? 'N° de transaction' : 'Référence du virement' }} @unless ($mobileMoney)<span class="font-normal text-text-muted">(facultatif)</span>@endunless</label>
                    @if ($mobileMoney)
                        {{-- Exemple inventé, sans données réelles : il montre où trouver le numéro. --}}
                        <p class="mb-2 rounded-md border border-border bg-bg p-3 text-sm text-text-muted"><span class="block text-xs font-semibold">Exemple de SMS {{ $order->paymentLabel() }}</span>
                            Transfert de {{ gnf($order->total) }} réussi. ID de la transaction : <mark class="rounded-sm bg-warning-soft px-1 font-mono font-bold break-all text-on-warning-soft">PP261227.1405.C12345</mark></p>
                    @endif
                    <input class="input @error('reference') is-invalid @enderror" id="reference" name="reference" maxlength="60" value="{{ old('reference') }}" autocomplete="off" autocapitalize="characters" spellcheck="false"
                           placeholder="{{ $mobileMoney ? 'Recopiez le n° du SMS' : '' }}" @required($mobileMoney)>
                    <x-error-for name="reference" />
                    <p class="error" data-error="*" role="alert" hidden></p>
                    <button class="btn btn-secondary mt-3" type="submit">Envoyer la capture</button>
                </form>
                @vite('resources/js/formulaires.js')
            @endif

            @unless ($manual || $order->isDelivered())
                <a href="{{ route('invoice.whatsapp', $order) }}" class="btn btn-whatsapp btn-lg mt-4">
                    <x-icon name="message" :size="20" /> {{ $order->whatsapp_sent_at ? 'Renvoyer sur WhatsApp' : 'Envoyer ma commande sur WhatsApp' }}
                </a>
            @endunless
        </section>
    @endif

    @if ($order->isDelivered() && $order->source !== \App\Models\Order::MANUAL)
        <section class="section scroll-mt-4" id="avis">
            <h2 class="section-title">{{ $order->review ? 'Votre avis' : 'Votre commande est livrée : votre avis ?' }}</h2>
            @if ($order->canBeReviewed())
                <form method="POST" action="{{ route('invoice.review', $order) }}">
                    @csrf
                    <fieldset>
                        <legend class="sr-only">Votre note</legend>
                        <div class="grid grid-cols-5 gap-2">
                            @foreach ([1 => 'Très mauvais', 2 => 'Mauvais', 3 => 'Moyen', 4 => 'Bien', 5 => 'Très bien'] as $n => $word)
                                <label class="choice min-h-tap flex-col items-center gap-0 p-2 text-center has-[:checked]:p-[7px]">
                                    <input type="radio" name="rating" value="{{ $n }}" class="sr-only" required @checked((int) old('rating', $order->review?->rating) === $n)>
                                    <span class="font-bold" aria-hidden="true">{{ $n }} <span class="text-star">★</span></span>
                                    <span class="text-xs text-text-muted">{{ $word }}</span>
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    @error('rating')<p class="error">{{ $message }}</p>@enderror
                    <label class="label mt-3" for="comment">Un mot pour les autres clients <span class="font-normal text-text-muted">(facultatif)</span></label>
                    <textarea class="input" id="comment" name="comment" rows="2" maxlength="500">{{ old('comment', $order->review?->comment) }}</textarea>
                    @error('comment')<p class="error">{{ $message }}</p>@enderror
                    <p class="help">Avis public, signé « {{ \App\Models\Review::signature($order->customer_name) }} ».</p>
                    <button class="btn btn-primary mt-2" type="submit">{{ $order->review ? 'Modifier mon avis' : 'Envoyer mon avis' }}</button>
                </form>
                @if ($order->review?->reply)<p class="mt-3 rounded-md bg-surface p-3 text-sm"><strong>{{ $store->name }} :</strong> {{ $order->review->reply }}</p>@endif
            @else
                <p class="text-sm text-text-muted">Votre client peut laisser son avis ici.</p>
            @endif
        </section>
    @endif

    <section class="section">
        <h2 class="section-title">Détail</h2>
        @include('shop._summary', ['items' => $order->items, 'order' => $order])
    </section>

    <section class="section border-b-0 text-sm">
        <p><span class="text-text-muted">Nom :</span> {{ $order->customer_name }}</p>
        <p><span class="text-text-muted">Service :</span> {{ $order->delivery_method_name }}</p>
        @if ($order->deliver_on)<p><span class="text-text-muted">Pour :</span> <strong>{{ $order->deliveryTime() }}</strong></p>@endif
        @if ($order->address)<p><span class="text-text-muted">Adresse :</span> {{ $order->address }}</p>@endif
        @include('admin.orders._answers', ['class' => ''])
        <p class="mt-3 text-text-muted">Gardez ce lien : il montre l'état de votre commande.</p>
        <a href="{{ route('shop.show', $store) }}" class="mt-4 inline-block font-semibold text-accent">Retour à la boutique</a>
    </section>
</x-layouts.shop>
