@php $plans = \App\Support\Plans::all(); @endphp
<x-layouts.base title="Votre boutique sur WhatsApp, faite pour la Guinée"
    description="Créez votre boutique en 2 minutes. Vos clients commandent, la commande arrive sur votre WhatsApp. Payé en GNF par Orange Money, sans carte, sans prélèvement." class="bg-bg">

    <header class="px-4 lg:px-8">
        <div class="mx-auto flex h-16 max-w-admin items-center gap-2 lg:h-20 lg:max-w-wide">
            <img src="{{ asset('favicon.svg') }}" alt="" class="size-8" width="32" height="32">
            <span class="text-lg font-extrabold text-accent">Wanllan</span>
            <a href="{{ route('login') }}" class="ml-auto inline-flex min-h-tap items-center text-sm font-semibold text-accent lg:text-base">Se connecter</a>
        </div>
    </header>

    <main>
        <div class="mx-auto max-w-admin lg:max-w-wide"><x-flash /></div>
        {{-- 1. Hero --}}
        <section class="px-4 pt-6 pb-10 lg:px-8 lg:pt-10 lg:pb-20">
            <div class="mx-auto max-w-admin lg:grid lg:max-w-wide lg:grid-cols-2 lg:items-center lg:gap-14">
            <div>
            <p class="badge badge-accent mb-3">Fait pour la Guinée 🇬🇳</p>
            <h1 class="text-[34px] leading-[40px] font-extrabold lg:text-[52px] lg:leading-[60px]">Votre boutique sur WhatsApp, en 2 minutes.</h1>
            <p class="mt-4 text-lg text-text-muted lg:text-xl lg:font-normal">Vos clients voient vos produits et vos prix, choisissent, et la commande arrive toute prête sur votre WhatsApp. Plus besoin de répondre 50 fois « c'est combien ? ».</p>
            <a href="{{ route('register') }}" class="btn btn-primary btn-lg mt-6 lg:w-auto lg:px-10">Créer ma boutique gratuitement</a>
            <p class="help text-center lg:text-left">Sans carte bancaire. En GNF. Paiement Orange Money ou MTN.</p>
            </div>
            {{-- sizes « 50vw » exprès : sur téléphone, la version légère (47 Ko) suffit, même en 3G. --}}
            <div class="relative mt-8 pb-10 lg:mt-0 lg:pb-14">
                <img src="{{ asset('img/commercante.webp') }}" srcset="{{ asset('img/commercante.webp') }} 720w, {{ asset('img/commercante-1200.webp') }} 1200w" sizes="(min-width: 960px) 530px, 50vw"
                     alt="Une commerçante lit une commande sur son téléphone, dans sa boutique de chaussures et de pagnes" width="720" height="540" fetchpriority="high"
                     class="aspect-[4/3] w-full rounded-lg object-cover shadow-card">
                <img src="{{ asset('img/vitrine.webp') }}" alt="Exemple de vitrine créée avec Wanllan : photos, prix en GNF et panier" width="390" height="741"
                     class="absolute bottom-0 left-3 w-[31%] rounded-lg border-4 border-white shadow-pop lg:left-6 lg:w-[34%]">
            </div>
            </div>
        </section>

        {{-- 2. Le problème --}}
        <section class="bg-surface px-4 py-10 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-admin lg:max-w-wide">
            <h2 class="text-xl font-bold lg:text-display">Vendre sur WhatsApp, c'est épuisant</h2>
            <ul class="mt-4 space-y-3 lg:mt-6 lg:grid lg:grid-cols-2 lg:gap-5 lg:space-y-0">
                <li class="card p-4"><strong>Les mêmes questions toute la journée.</strong> « C'est combien ? », « Il y a ma taille ? », « Vous livrez à Ratoma ? »… et la vente se perd dans la discussion.</li>
                <li class="card p-4"><strong>Les outils d'ailleurs ne sont pas faits pour nous.</strong> Prix en dollars, paiement par carte, prélèvements automatiques difficiles à arrêter. Pas d'Orange Money, pas de GNF.</li>
            </ul>
            </div>
        </section>

        {{-- 3. Comment ça marche --}}
        <section class="px-4 py-10 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-admin lg:max-w-wide">
            <h2 class="text-xl font-bold lg:text-display">Comment ça marche</h2>
            <ol class="mt-5 space-y-8 lg:mt-8 lg:grid lg:grid-cols-3 lg:gap-8 lg:space-y-0">
                @foreach ([
                    ['client', 'Un jeune homme choisit un article sur son téléphone, assis dans la rue', 'Vos clients choisissent', 'Vous partagez votre lien dans vos pubs, votre statut et vos groupes. Ils voient vos photos et vos prix en GNF, sans rien installer.'],
                    ['preparation', 'Un vendeur met une paire de baskets dans un sac, son téléphone posé sur le comptoir', 'Vous préparez', 'La commande arrive complète sur votre WhatsApp : articles, tailles, total, adresse et paiement.'],
                    ['livraison', 'Un livreur à moto remet un colis à une cliente devant chez elle', 'Vous livrez, vous êtes payé', 'Orange Money, MTN MoMo ou espèces à la livraison. L\'argent va directement chez vous.'],
                ] as $i => [$img, $alt, $t, $d])
                    <li>
                        <img src="{{ asset('img/'.$img.'.webp') }}" alt="{{ $alt }}" width="720" height="540" loading="lazy" class="aspect-[4/3] w-full rounded-lg object-cover">
                        <div class="mt-3 flex gap-3">
                            <span class="grid size-9 shrink-0 place-items-center rounded-pill bg-accent font-bold text-on-accent">{{ $i + 1 }}</span>
                            <div><h3 class="text-lg font-bold">{{ $t }}</h3><p class="text-text-muted">{{ $d }}</p></div>
                        </div>
                    </li>
                @endforeach
            </ol>
            </div>
        </section>

        {{-- 4. Ce qui change avec Wanllan --}}
        <section class="bg-surface px-4 py-10 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-admin lg:max-w-wide">
            <h2 class="text-xl font-bold lg:text-display">Ce qui change avec Wanllan</h2>
            <div class="mt-4 grid gap-3 md:grid-cols-2 lg:mt-6 lg:grid-cols-3 lg:gap-5">
                @foreach ([
                    ['wallet', 'Pas de mauvaise surprise sur votre argent', 'Vous payez un mois ou un an à la fois, par Orange Money. Aucune carte, aucun prélèvement automatique. Vous arrêtez quand vous voulez.'],
                    ['truck', 'Le paiement à la livraison, sous votre contrôle', 'Activez-le ou bloquez-le, fixez un montant maximum, choisissez les zones, bloquez un client qui a déjà refusé un colis.'],
                    ['pin', 'La Guinée dans l\'app', 'Prix en GNF, numéros +224, livraison par commune de Conakry et par ville : Kankan, Labé, Nzérékoré…'],
                    ['chart', 'Savoir quelle pub fait vendre', 'Chaque lien est étiqueté : vous voyez combien de visites et de ventes viennent de Facebook, TikTok ou WhatsApp.'],
                    ['signal', 'Rapide même en 3G', 'Pages légères et photos compressées automatiquement : vos clients ne s\'impatientent pas.'],
                    ['lock', 'Un paiement facile à vérifier', 'Le client envoie sa capture et le n° de transaction Orange Money ou MTN. Vous seul les voyez, et un n° déjà utilisé est signalé.'],
                    ['phone', 'Votre livreur a tout sur son téléphone', 'Adresse, créneau choisi par le client, montant à encaisser : un message WhatsApp suffit. Vous êtes prévenu quand il a livré.'],
                    ['tag', 'Codes promo', '« TABASKI10 : −10 % » : partagez le lien, la remise se met toute seule et vous voyez ce qu\'elle rapporte. Formules Commerçant et Pro.'],
                    ['star', 'Des avis de clients livrés', 'Seul un client qui a reçu sa commande peut noter votre boutique. De quoi rassurer les suivants.'],
                    ['bag', 'Prix de gros automatiques', 'Dès 6 pièces, le prix baisse tout seul, même en tailles mélangées. Le client voit combien il en manque pour en profiter.'],
                    ['list', 'Votre liste de produits en une fois', 'Collez votre liste WhatsApp ou envoyez votre fichier Excel : vous vérifiez, puis tout est dans la boutique.'],
                    ['users', 'Vos employés, sans vos chiffres', 'Chacun son accès : ils préparent les commandes et suivent le stock. Vous voyez qui a fait quoi. Formule Pro.'],
                ] as [$icon, $t, $d])
                    <div class="card flex gap-3 p-4 md:block">
                        <span class="grid size-11 shrink-0 place-items-center rounded-md bg-accent-soft text-accent"><x-icon :name="$icon" /></span>
                        <div>
                            <h3 class="font-bold md:mt-3">{{ $t }}</h3>
                            <p class="text-sm text-text-muted">{{ $d }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
            {{-- Le réglage le plus demandé, montré tel qu'il est dans l'app. --}}
            <div class="mt-6 overflow-hidden rounded-lg bg-accent text-on-accent md:grid md:grid-cols-2 md:items-center lg:mt-8">
                <div class="p-5 lg:p-10">
                    <h3 class="text-xl font-bold lg:text-display">Un client a refusé un colis ? La prochaine fois, il paie d'abord.</h3>
                    <ul class="mt-4 space-y-2">
                        @foreach (['Paiement à la livraison activé ou coupé en un appui', 'Montant maximum que vous choisissez', 'Zones où l\'on paie d\'abord', 'Client bloqué s\'il a déjà refusé'] as $point)
                            <li class="flex gap-2"><x-icon name="check" :size="20" class="mt-0.5 shrink-0" /> {{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
                <div class="flex justify-center px-5 md:self-end md:pt-8">
                    <img src="{{ asset('img/paiements.webp') }}" alt="Réglage du paiement à la livraison : interrupteur et montant maximum en GNF" width="390" height="600" loading="lazy"
                         class="w-[70%] max-w-[270px] rounded-t-lg border-4 border-b-0 border-white">
                </div>
            </div>
            </div>
        </section>

        {{-- 5. Prix --}}
        <section class="px-4 py-10 lg:px-8 lg:py-16" id="prix">
            <div class="mx-auto max-w-admin lg:max-w-wide">
            <h2 class="text-xl font-bold lg:text-display">Des prix en GNF, sans engagement</h2>
            <p class="mt-1 text-text-muted">Commencez gratuitement. Payez seulement quand votre boutique vend.</p>
            <div class="mt-4 grid gap-3 md:grid-cols-3 lg:mt-6 lg:gap-5">
                @foreach ($plans as $key => $p)
                    <div class="card flex flex-col p-4 {{ $key === 'merchant' ? 'border-2 border-accent' : '' }}">
                        @if ($key === 'merchant')<span class="badge badge-accent mb-2 self-start">Recommandé</span>@endif
                        <p class="text-lg font-bold">{{ $p['name'] }}</p>
                        <p class="text-sm text-text-muted">{{ $p['for'] }}</p>
                        <p class="mt-3 text-2xl font-extrabold">{{ $p['monthly'] ? gnf($p['monthly']) : 'Gratuit' }}@if ($p['monthly'])<span class="text-sm font-normal text-text-muted"> / mois</span>@endif</p>
                        @if ($p['monthly'])<p class="text-sm text-text-muted">ou {{ gnf(\App\Support\Plans::yearly($key)) }} / an : 2 mois offerts</p>@endif
                        <ul class="mt-3 flex-1 space-y-1 text-sm">
                            @foreach ($p['features'] as $f)<li class="flex gap-2"><x-icon name="check" :size="16" class="mt-0.5 shrink-0 text-success" /> {{ $f }}</li>@endforeach
                        </ul>
                    </div>
                @endforeach
            </div>
            <p class="help">Mise en place de votre boutique par notre équipe (produits et photos) : {{ gnf(config('wanllan.prices.setup')) }}, une seule fois.</p>
            </div>
        </section>

        {{-- 6. Questions --}}
        <section class="bg-surface px-4 py-10 lg:px-8 lg:py-16">
            <div class="mx-auto max-w-admin lg:max-w-wide">
            <h2 class="text-xl font-bold lg:text-display">Vos questions</h2>
            <div class="mt-4 space-y-2 lg:mt-6 lg:grid lg:grid-cols-2 lg:items-start lg:gap-3 lg:space-y-0">
                @foreach ([
                    ['Mes clients doivent-ils installer une application ?', 'Non. Ils ouvrent simplement votre lien depuis WhatsApp, Facebook ou TikTok.'],
                    ['Est-ce que je dois avoir WhatsApp Business ?', 'Non, WhatsApp normal suffit. Avec WhatsApp Business, vous pouvez en plus mettre votre lien dans le message d\'accueil automatique.'],
                    ['Comment je paie l\'abonnement ?', 'Par Orange Money ou MTN, un mois ou un an à la fois. Rien n\'est prélevé automatiquement : à la fin, votre boutique repasse en Découverte, sans rien perdre.'],
                    ['Et si un client paie à la livraison puis refuse le colis ?', 'Vous pouvez limiter le paiement à la livraison à un montant maximum, à certaines zones, et le bloquer pour ce client.'],
                    ['Wanllan prend-il une commission sur mes ventes ?', 'Non. L\'argent de vos ventes va directement sur votre Orange Money, votre MTN ou dans votre main.'],
                    ['Ça marche avec une petite connexion ?', 'Oui. Les pages sont légères et les photos compressées automatiquement.'],
                ] as [$q, $a])
                    <details class="card p-4">
                        <summary class="cursor-pointer font-semibold">{{ $q }}</summary>
                        <p class="mt-2 text-text-muted">{{ $a }}</p>
                    </details>
                @endforeach
            </div>
            </div>
        </section>

        {{-- 7. Appel final --}}
        <section class="px-4 py-12 text-center lg:px-8 lg:py-16">
            <div class="mx-auto max-w-admin lg:max-w-wide">
            <h2 class="text-2xl font-extrabold lg:text-[36px] lg:leading-[44px]">Wanllan, « aide-moi » en poular.</h2>
            <p class="mt-2 text-text-muted">C'est exactement ce qu'on fait : vous aider à vendre.</p>
            <a href="{{ route('register') }}" class="btn btn-primary btn-lg mt-6 lg:w-auto lg:px-10">Créer ma boutique gratuitement</a>
            <a href="{{ \App\Services\WhatsAppMessage::url(config('wanllan.support_whatsapp'), 'Bonjour Wanllan, j\'ai une question sur la boutique WhatsApp.') }}"
               class="mt-3 block text-sm font-semibold text-accent" target="_blank" rel="noopener">Une question ? Écrivez-nous sur WhatsApp</a>
            </div>
        </section>
    </main>

    <footer class="border-t border-border px-4 py-6 text-center text-xs text-text-muted">
        Wanllan · Conakry, Guinée · Support {{ config('wanllan.support_hours') }}
        <span class="mt-1 block">Wanllan est un service <span class="font-semibold">Hakil Group</span>.</span>
        <span class="mt-1 block">Photos d'illustration créées avec une IA : ces personnes ne sont pas des clients de Wanllan.</span>
        <span class="mt-2 block">
            <a href="{{ route('legal.terms') }}" class="font-semibold text-accent">Conditions</a> ·
            <a href="{{ route('legal.privacy') }}" class="font-semibold text-accent">Confidentialité</a>
        </span>
    </footer>
</x-layouts.base>
