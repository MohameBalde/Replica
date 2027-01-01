# CLAUDE.md

## Qui je suis

- **Mohamed Baldé** (pseudo Houston23), Conakry, Guinée. Appelle-moi **Mohamed**.
- Réponds **toujours en français**, de façon structurée et concrète.
- Sois mon guide en **marketing** et en **développement de mes business**.

## Comment travailler avec moi

- J'utilise surtout mon **téléphone**. Je partage mes documents sur **WhatsApp Business** : les PDF et DOCX s'y affichent mal, donc propose une **version PNG** des plans et des documents à partager.
- J'ai du mal à planifier mes semaines : donne-moi des **plans par étapes avec des dates claires**.
- Recommande une option au lieu de lister toutes les possibilités.

## Formation et profil

- Étudiant en Génie Informatique et Télécommunications (GIT), Université Nongo Conakry (UNC). En L4 (S7), concentration **Réseaux et Télécommunications**.
- **Projet de fin de cycle** (en binôme) : supervision réseau centralisée et détection d'anomalies (Zabbix/SNMP, Grafana/Prometheus, Python/Flask, VM Debian sous VMware).
  - Partie technique : **décembre 2026**. Mémoire : **mars 2027**. Soutenance : **avril 2027**.
- Stage au Département digital d'une banque guinéenne (septembre 2026) : services Bank to Wallet et Wallet to Bank avec Orange Money, ouverture de comptes, caisse, prospection.
- Portfolio : https://mohamed-balde.vercel.app/ — Administrateur Réseaux & Systèmes (réseaux, supervision, Windows Server, VoIP). Je cherche un emploi dans ce domaine.

## Apprentissage en cours

- Google Cybersecurity Professional Certificate (Coursera), puis CompTIA Security+.
- Parcours visé : CCNA → Linux → Windows Server → Cloud/Azure → VoIP.
- Anglais (cours Coursera).

## Projets et activités

- **Réseau Wi-Fi perso** : Starlink → MikroTik Hotspot (tickets via Mikhmon) → antennes Grandstream. Objectif : VPN ou VPS pour le gérer depuis mon téléphone.
- **Makiti** (« le marché ») : marketplace e-commerce guinéenne multi-villes (Conakry, Kankan, Labé, Nzérékoré), sur Railway avec MySQL. C'est aussi la marque de mon activité d'intermédiaire.
- **Intermédiaire commercial** (marge par vente) : maillots, PC et sacs (boutique familiale), chaussures et habits (avec mon partenaire Nimaga).
- **Services informatiques** : installation de logiciels, licences, mises à jour, dépannage logiciel.
- **E-commerce** : NimStore, SoumamoShop, NimsDecore (dropshipping). Promotion via TikTok et Canva.
- **Hakil Group** (choisi le 23 octobre 2026 avec son associé Nimaga) : le groupe qui porte Wanllan et les projets à venir ; remplace **Balde Tech** (choisi le 17 octobre) comme signature : « Wanllan est un service Hakil Group » (pied de page de wanllan.com depuis le 28 octobre). Domaines **hakilgroup.com** et **hakil.africa** encore libres au 28 octobre, pas achetés (≈ 10 $/an pour le .com, chez Spaceship). Logo recommandé : « L'Ascension » (pas encore choisi). Pas encore d'entreprise déclarée : les pages Conditions et Confidentialité restent au nom de Mohamed Baldé (`WANLLAN_LEGAL_NAME`).
- **Balde Media** : média digital (TikTok @balde_media), présentateur virtuel 3D « Monsieur Macro ».
- **Développement** : application Laravel pour un centre de formation.
- Stack que je connais : **Laravel, MySQL, Railway, Python/Flask, Vercel**.

## Ambitions

- Devenir un « géant de la Tech » en partant de la Guinée.
- Repérer des projets qui marchent aux États-Unis, en Europe ou en Asie et les **adapter au marché guinéen** (français, GNF, Orange Money / MTN MoMo, mobile d'abord).
- Monter une équipe et vendre des **micro-logiciels sur mesure**.
- Ouvrir une boutique physique de chaussures importées de Chine.
- Faire de Balde Media une vraie plateforme média.
- Idées en réflexion : antivol pour téléphones Android, chansons personnalisées.

## Ce dépôt : Replica

Le dépôt contient les 11 skills **Replica** dans `.claude/skills/` (MIT, copiés depuis `github.com/Jakeschincariol/replica-skill` @ `77c9436`). Ordre :

`recon → architect → design → build → backend → test → diff → entrepreneur → brand → launch → deploy`

Chaque skill écrit dans `replica/`. Règle : on clone **les fonctionnalités**, jamais le code, le logo, les textes ni le contenu de l'original.

### Projet en cours : **Wanllan**, boutique WhatsApp pour la Guinée (modèle : Take App)

- **Nom : Wanllan** (orthographe exacte : W-a-n-l-l-a-n), « aide-moi » en poular. Signature : « Wanllan · Votre boutique sur WhatsApp ». Couleurs : indigo du leppi `#3730a3` + or `#f59e0b`. Détails : `replica/brand.md`.

- Code : `boutique/` (Laravel 12, MySQL, Tailwind 4). Tests : `cd boutique && php artisan test`. Démo : `php artisan migrate:fresh --seed` (connexion 620 00 00 00 / password).
- Fait : recon, architecture, design, construction (22 fonctions indispensables sur 22), avis des utilisateurs de Take App (`replica/fixes.md`).
- Demande de Mohamed : le paiement à la livraison est activable / bloquable par le commerçant (boutique, plafond, zone, client).
- Angle retenu : « Votre boutique WhatsApp, faite pour la Guinée » + promesse « payé en GNF par Orange Money, sans carte, sans prélèvement ».
- Lancement préparé : prix en GNF (`replica/launch/pricing.md`), page d'accueil à `/`, plan daté (`replica/launch/launch-plan.md`).
- **Espace « Gestion »** pour l'équipe, sur téléphone (`/gestion`, code dans `boutique/app/Http/Controllers/Team/`) : liste des boutiques, enregistrement des paiements Orange Money avec message de confirmation WhatsApp, relances, suspension / réactivation, historique des actions. Accès donné seulement en ligne de commande : `artisan wanllan:equipe <numéro>`. La commande `wanllan:abonnement` existe toujours. En ligne (PR #2), Mohamed y a accès.
- **Mot de passe oublié** (28 octobre, sans SMS ni e-mail) : le commerçant écrit au support sur WhatsApp depuis `/mot-de-passe-oublie` ; dans Gestion, « Créer un lien de mot de passe » prépare un message WhatsApp vers le numéro du compte (jamais un autre numéro), lien valable 1 h, une seule fois. Secours (compte sans boutique, ou membre de l'équipe) : `artisan wanllan:mot-de-passe <numéro>`.
- Affichage ordinateur (PR #3, en ligne) : menu à gauche dès 960 px, vitrine en largeur.
- **Plan « poste de pilotage »** (après comparaison avec le site de Take App, avant la bêta), fait les 17 et 18 octobre : **Accueil** du commerçant (`/admin`, PR #4) ; commandes en tableau et **actions en masse** ; **messages WhatsApp prêts** et **facture imprimable / PDF** avec QR code ; **commande saisie à la main** ; **Réglages > Commande** : questions au client (point de repère) et horaires d'ouverture. Parité 95,3 / 100.
- Lot 3 (PR #6, en ligne le 22 octobre) : espace commerçant **installable** sur l'écran d'accueil (page « Pas de connexion »), **image pour le statut** WhatsApp / TikTok (Partager), **export des commandes** pour Excel.
- Lot 4 (22 octobre) : **suppléments payants** par produit (ex. flocage avec nom et numéro), copiés sur la commande. Parité 97,4 / 100.
- Reste du modèle, volontairement pas fait : plusieurs boutiques par compte, taxes.
- **Alerte « nouvelle commande »** (28 octobre) : notifications web sur les appareils du commerçant, activées depuis l'Accueil (« Activer les alertes ») ; sur iPhone, seulement depuis l'app ajoutée à l'écran d'accueil. Clés VAPID créées seules dans `storage/app/private/vapid.json` sur le serveur.
- Lot 5 (27 décembre) : **logo et photo de couverture** par boutique (Réglages > Boutique), page d'accueil avec des **photos de personnes** (fictives, créées avec une IA dans Canva : toujours le dire, ne jamais les présenter comme de vrais clients).
- Lot 6 (27 décembre) : **n° de transaction obligatoire** pour Orange Money / MTN (doublon signalé), **fiche course du livreur** (`/course/{jeton}`, sans connexion, 7 jours au plus) et bouton **« Relancer »** pour les commandes jamais envoyées sur WhatsApp.
- Lot 7 (27 décembre) : **codes promo** (Réglages > Promos, formules Commerçant et Pro, lien `?promo=CODE`) et **avis clients** (seulement après une commande livrée, page `/{boutique}/avis`, réponse et masquage dans Commandes > Avis ; la note reste toujours comptée).
- Lot 8 (27 décembre) : **fiche produit écrite par l'IA** à partir de la photo (nom, description, texte de statut), formule **Pro** seulement, 60 fiches par mois. **Éteinte** tant que Mohamed n'a pas posé sa clé Anthropic avec `artisan wanllan:ia` (étapes : `replica/deploy.md`). Modèle complet par défaut, modèle économique avec `--modele=economique` ; à choisir après `--comparer`.
- Lot 9 (30 décembre) : **comptes employés** (Réglages > Employés, formule **Pro**, 5 au plus). Le patron envoie une invitation WhatsApp (`/rejoindre/{jeton}`, 7 jours, une fois), l'employé choisit son mot de passe. Il voit commandes, stock et Partager ; jamais les chiffres, clients, réglages, paiements, abonnement. Option « produits et prix ». **Historique** par commande (qui a fait quoi) et par stock. Toute nouvelle page admin est **fermée aux employés par défaut** : l'ouvrir dans `StoreMember::ROUTES` si besoin.
- Lot 10 (30 décembre) : **jour et heure de livraison** au choix du client (Réglages > Livraison, toutes formules, éteint au départ) : jours, 4 créneaux au plus, délai, obligatoire ou non, coupable par mode de livraison. Le commerçant peut aussi fixer ou changer le rendez-vous sur une commande. Filtres « À livrer aujourd'hui » (retards compris) et « Livraisons à venir ». Règles dans `app/Support/DeliverySlots.php`.
- Lot 11 (30 décembre) : **import d'une liste de produits** (Produits > Importer une liste, toutes formules) : liste collée depuis WhatsApp, fichier Excel (.xlsx) ou CSV, 500 lignes au plus ; page de vérification avant tout enregistrement ; « Télécharger mes produits » pour changer les prix dans Excel et renvoyer le fichier (le stock n'est remplacé que si on le demande). **Prix de gros** par produit (3 paliers, tailles mélangées, toutes formules), comptés dans le panier et dans les commandes saisies à la main. Recherche et filtre « Sans photo » dans Produits. Code : `app/Support/ProductSheet.php`, `app/Services/ProductImport.php`.
- Lot 12 (1er janvier 2027) : **ajout de produits fiabilisé** après les retours des vendeurs (« la même image revient », « l'image ne vient pas »). Causes : le bouton Retour ramenait l'ancien formulaire avec sa photo cachée, et une erreur de saisie ou une photo de plus de 8 Mo perdait la photo sans prévenir. Maintenant : aperçu des photos, « Retirer », « Mettre en premier », photo allégée sur le téléphone (`resources/js/formulaires.js`, `produit.js`), formulaire envoyé sans recharger la page (`data-garder` + `KeepForm`), pas de doublon si la connexion coupe (`form_key`), « Enregistrer et ajouter un autre », carte « Partager sur WhatsApp » après l'ajout. Même protection pour le logo, la couverture et la capture de paiement du client. IA (toujours éteinte) : 3 photos lues, catégorie proposée, infos à compléter d'un geste, annulation, vraie autre version. Tout nouveau formulaire avec photo : mettre `data-garder` et `<x-error-for>`.
- **Demande de Mohamed (30 décembre)** : finir toutes les fonctions qui manquent, IA comprise, PUIS faire 3 vidéos démo séparées (client, vendeur, administration) : téléphone en 3D, motion design, voix off naturelle, non robotisée, gérée par Claude (ne pas lui demander d'enregistrer la voix). **Vidéos faites le 31 décembre** : `replica/demos/` (sources, droits de la voix et de la musique dans le README). Scène IA à ajouter quand l'IA sera ouverte. Données fictives : ne jamais les présenter comme de vrais clients.
- Relecture du modèle le 27 décembre : 8 fonctions manquantes ajoutées à la grille, parité **93,9 / 100** après le lot 11. Plan 2027 recommandé : `replica/roadmap-2027.md` (PNG à côté).
- Piège connu : les tests tournent sur SQLite, qui ne vérifie pas la longueur des colonnes. Avant une PR qui touche la base, relancer aussi les tests sur MariaDB (voir `replica/build-log.md`, bug « Payée en partie » corrigé le 18 octobre).
- Hébergement choisi : **AWS Lightsail, région Paris** (serveur 1 Go à 7 $/mois, sauvegardes quotidiennes). Étude comparative et raisons : `replica/hosting.md`. Mohamed a une carte qui paie en dollars. Compte AWS ouvert le 16 octobre (double authentification par passkey, alerte de budget à 10 $).
- Domaine **wanllan.com** acheté chez **Spaceship** le 17 octobre 2026 (9,08 $, puis 10,18 $/an, renouvellement automatique) ; DNS chez Spaceship. E-mail pro : Zoho Mail formule gratuite, configuré le 17 octobre sur wanllan.com (MX, SPF, DKIM, DMARC chez Spaceship) : contact@wanllan.com (administrateur, organisation « Balde Tech ») et mohamedbalde@wanllan.com ; 3 boîtes libres sur 5.
- **En ligne depuis le samedi 17 octobre 2026** sur https://wanllan.com (PR #1 fusionnée, commit `db0932d`). Serveur `wanllan-1` (Lightsail Paris, Ubuntu 24.04, IP fixe 13.38.196.183), HTTPS Let's Encrypt renouvelé seul, copie de la base chaque nuit. Le serveur regarde `main` toutes les 2 minutes, lance les tests sur place et revient seul à la version précédente si le site ne répond plus. Les mises à jour passent par une PR que Mohamed fusionne. Commandes et état : `replica/deploy.md`.
- Le compte GitHub de Mohamed est bloqué pour facturation : GitHub Actions ne tourne pas (le serveur n'en dépend pas).
- Reste à faire : vérifier les instantanés automatiques Lightsail (3 h) et le nom du compte Orange Money affiché, créer la surveillance UptimeRobot, finir le test de la boutique Balde-tech sur téléphone (commande, aperçu WhatsApp).
- **À finaliser après la bêta** (plan du 22 octobre, détail et calendrier : `replica/roadmap-apres-beta.md`, version PNG à côté) :
  1. ~~alerte « nouvelle commande »~~ (fait le 28 octobre), ~~n° de transaction Mobile Money obligatoire~~ (fait le 27 décembre) ;
  2. ~~fiche course livreur et bouton « Relancer »~~ (fait le 27 décembre) ;
  3. du 9 au 15 novembre : retours de la bêta ; **Google Sheets** seulement si 2 commerçants le demandent ;
  4. ~~descriptions par IA~~ (fait le 27 décembre, formule Pro) ; reporté : FCFA / autres pays.
- Suite : bêta du 26 octobre, puis brique 2 (caisse et stock hors ligne) en janvier 2027.

### Autres pistes

1. **App de caisse et de stock pour boutiques guinéennes**, sur le modèle de Loyverse. En plus : français et GNF, carnet de crédit clients, reçu par WhatsApp, Orange Money / MTN MoMo. Premiers clients : la boutique familiale et Nimaga. Stack : Laravel + MySQL sur Railway.
2. **Portail de vente de tickets Wi-Fi**, sur le modèle de XenFi (références secondaires : Powerlynx, PHPNuxBill). Le client paie par Orange Money / MTN MoMo et le compte est créé automatiquement sur le MikroTik. À vérifier d'abord : l'accès à une API de paiement qui couvre la Guinée. Plan B : génération et envoi automatique du ticket après confirmation manuelle du paiement.
3. **Améliorer Makiti** avec `/replica-entrepreneur` sur les avis de Jumia et Coin Afrique.

### Contraintes de calendrier

- Les projets Replica doivent tenir **avant décembre 2026** : décembre est réservé à la partie technique du projet de fin de cycle.
- Rythme réaliste : environ 1 h par jour en semaine et 3 h le week-end.
