# Journal de construction

App : `boutique/` (Laravel 12.78, PHP 8.3, MySQL 8 / MariaDB, Tailwind 4, CSS final 7,8 Ko gzip, pas de framework JS : deux petits fichiers pour les photos, `resources/js/`, et quelques scripts en ligne).
Tests : 252 tests, verts sur SQLite et sur MariaDB (au 1er janvier 2027). Parcours rejoués dans Chromium de 320 à 1366 px, zéro erreur console.
Parité (`replica-diff/parity.py`) : **93,9 / 100**, indispensables **22 sur 22**. La note était de 98,1 avant la relecture du modèle le 27 décembre, qui a ajouté 8 fonctions manquantes à la grille (87,8), puis les comptes employés, le jour de livraison, l'import et les prix de gros.

## 2027-01-01 : lot 12, photos des produits fiabilisées et aide IA améliorée

Retours des vendeurs : « l'image ne vient pas » et « c'est la même image qui revient » à partir du deuxième produit. Rejoué dans Chromium avec des photos de 12 et 50 mégapixels.

| cause trouvée | correction |
| --- | --- |
| Après un ajout, « Retour » ramenait l'ancien formulaire, avec l'ancienne photo encore attachée et rien pour la voir | la page du formulaire quitte l'historique ; chaque photo choisie est affichée |
| Un prix oublié, ou une photo de plus de 8 Mo : la page se rechargeait et la photo était perdue sans un mot | envoi sans recharger la page : erreurs sur place, photos et textes gardés ; photo réduite à 1600 px sur le téléphone avant l'envoi |
| Nouvelle photo sur un produit existant : elle passait derrière l'ancienne | « Mettre en premier », la première est la « Photo principale » |
| Connexion coupée après l'enregistrement : un deuxième essai créait un double | `form_key` : le même formulaire ne crée qu'un produit |
| Photo illisible : erreur 500 et produit créé sans photo | photos préparées avant d'écrire la fiche ; HEIC et photos géantes expliqués |

- Même protection pour le logo, la couverture et la **capture de paiement du client** (n° de transaction oublié : la capture reste).
- « Enregistrer et ajouter un autre » garde la catégorie ; après un ajout, « Partager sur WhatsApp » envoie la photo, le texte et le lien.
- **IA** (toujours éteinte, pas d'essai avec la vraie API) : jusqu'à 3 photos, catégorie prise dans celles de la boutique, infos à compléter d'un geste, annulation, « autre version » qui connaît la première, texte à partager gardé jusqu'à l'ajout. Un nom tapé par le commerçant n'est jamais remplacé sans son accord.
- Pour un nouveau formulaire : `data-garder` sur le formulaire, `<x-error-for name="…" />` sous chaque champ, `data-photo` sur un champ photo simple.

## 2026-12-30 : lot 11, import d'une liste et prix de gros

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| Produits > Importer une liste (coller, Excel, CSV) | fait | photos dans le fichier | les CSV d'Excel en français sont en Windows-1252 avec des « ; » ; un guillemet de pouces (« Écran 24" ») avalait les lignes suivantes |
| Vérifier la liste avant d'enregistrer | fait | corriger une ligne sur place | une ligne fausse bloque son produit entier, jamais la moitié des tailles ; le reste passe |
| Télécharger mes produits, le modèle Excel | fait | prix de gros et suppléments dans le fichier | un nom qui commence par « = » doit rester un texte, à l'aller comme au retour |
| Fiche produit, vitrine, panier : prix de gros | fait | — | compté sur toutes les tailles du produit ; pas de « Encore 4 pour… » si le stock ne suffit pas |
| Produits : recherche, « Sans photo » | fait | — | — |

- **Stock à part** : la liste peut dater d'avant les dernières ventes, donc le stock n'est remplacé que si le commerçant le coche.
- On ne devine pas : « iPhone 13 250 000 » demande un séparateur ; un produit en double dans la boutique est signalé.
- Fichiers venus de l'extérieur : 4 Mo au plus, 40 Mo une fois ouverts, 2 000 éléments, 500 lignes ; anciens .xls refusés avec une explication.
- Bibliothèque `openspout/openspout` 4.33.2 (la 5.3 avait des failles connues) ; `composer audit` sans alerte.
- Quantité maximale d'une ligne de panier : 999 (99 avant), pour la vente en gros.

## 2026-12-30 : lot 10, jour et heure de livraison

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| Réglages > Livraison : jours, créneaux, délai, obligatoire | fait | nombre maximum de livraisons par créneau | un seul jour par semaine et 2 jours de délai : il faut chercher sur 2 semaines pour qu'il reste un choix |
| Commande du client : « Jour et heure souhaités » | fait | — | un créneau peut passer pendant que le client remplit : revérifié par le serveur |
| Fiche commande : fixer, changer, retirer ; en retard | fait | — | un message « confirmer le jour » avec une date passée n'a pas de sens : il devient « Prévenir du retard » |
| Listes « À livrer aujourd'hui », « Livraisons à venir », Accueil | fait | — | le compte de l'Accueil et la liste suivent la même règle (`Order::scopeDueToday`), testés ensemble |

- Le rendez-vous est montré partout : WhatsApp, suivi du client, facture, fiche du livreur, export Excel.
- La date est gardée en texte « 2026-12-31 » (colonne `date`, sans conversion) : même comparaison sur MySQL et SQLite.
- Éteint par défaut : rien ne change pour les boutiques existantes.

## 2026-12-30 : lot 9, comptes employés (formule Pro)

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| Réglages > Employés | fait | — | un numéro qui a déjà un compte doit donner son propre mot de passe : l'invitation ne permet jamais de prendre un compte existant |
| Invitation (`/rejoindre/{jeton}`) | fait | — | WhatsApp ouvre le lien pour l'aperçu : l'ouvrir ne l'use pas |
| Espace employé (Accueil, Commandes, Produits, Partager, Compte) | fait | — | les SMS Orange Money arrivent chez le patron : les textes disent à l'employé de lui demander |
| Stock d'un produit (`/admin/produits/{id}/stock`) | fait | — | la correction s'ajoute aux ventes faites pendant la saisie, au lieu de les effacer |
| Historique d'une commande | fait | actions du livreur | le nom est recopié : il reste après le départ de l'employé |

- **Fermé par défaut** : un employé n'ouvre que les pages listées dans `StoreMember::ROUTES` (et `PRODUCT_ROUTES` si le patron l'autorise). Un test parcourt toutes les adresses de l'espace commerçant et vérifie le refus des autres, y compris celles qu'on ajoutera.
- **Prix** : sans l'option « produits et prix », une commande saisie à la main garde le prix du catalogue.
- **Départ** : accès coupé tout de suite sur tous les appareils, compte créé pour ce travail supprimé. Formule Pro terminée : accès en pause, rien n'est supprimé.
- Alertes de commande envoyées au patron et à ses employés actifs ; les avis, au patron seulement.
- Conditions et Confidentialité mises à jour.
- **Tests** : tous utilisent maintenant un dossier de fichiers factice (`tests/TestCase.php`). Un test qui ferme un compte avait effacé les photos de la démo locale ; le serveur n'était pas concerné (dossier séparé pendant ses tests).

## 2026-12-27 : lot 8, fiche produit écrite par l'IA (formule Pro)

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| « Écrire ma fiche avec l'IA » (formulaire produit) | fait, **éteint** tant que la clé n'est pas posée | essai avec la vraie API (aucune clé ici : réponses simulées dans les tests) | le serveur n'a que 5 processus PHP : 2 demandes en même temps au plus, 40 s au plus, aucun nouvel essai automatique |
| `artisan wanllan:ia` | fait | — | une clé qui ne marche pas n'est pas gardée, pour ne jamais montrer un bouton en panne |

- **Ce que ça fait** : la photo donne un nom, une description, un texte pour le statut WhatsApp et la liste de ce que l'IA ne peut pas voir (pointures, matière). Rien n'est enregistré tout seul ; un nom déjà tapé n'est jamais remplacé, et une description seulement après confirmation.
- **Règles données à l'IA** : pas de prix, de marque, de matière ni « original » si le commerçant ne l'a pas écrit ; jamais décrire la personne sur la photo.
- **Vie privée** : photo réduite à 768 px, sans position GPS ; aucune donnée client, ni nom de boutique. Annoncé dans Confidentialité et Conditions quand la fonction est ouverte.
- **Coût** : 60 fiches par boutique et par mois ; table `ai_usages` (jetons seulement, jamais le texte ni la photo). Estimation avant essai réel : environ 0,015 $ par fiche avec le modèle complet, quarante fois moins avec le modèle économique.

## 2026-12-27 : lot 7, vendre plus : codes promo et avis de clients livrés

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| Codes promo (Réglages > Promos) | fait | remise limitée à une catégorie | « une fois par client » et le nombre d'utilisations sont revérifiés pendant l'enregistrement, boutique verrouillée |
| Code dans le panier, ou lien `?promo=CODE` | fait | — | si le code ne vaut plus au moment de valider, le client voit d'abord le nouveau total |
| Avis (`/{boutique}/avis`, Commandes > Avis) | fait | photos dans l'avis | la règle « total = articles + livraison » de la base bloquait les remises : visible seulement sur MariaDB |

- **Codes promo** : en % ou en GNF, minimum d'achat, dernier jour, nombre maximum, une fois par client. Remise sur les articles, jamais sur la livraison. Annuler la commande rend l'utilisation. Réservés aux formules **Commerçant et Pro** (`Plans`, clé `promos`) ; si la formule se termine, les codes sont en pause, pas supprimés.
- **Avis** : seulement après une commande **livrée**, passée par un client sur la vitrine ; jamais par le commerçant connecté, ni sur une commande saisie à la main. Signature « Aïcha B. ». Le commerçant peut répondre ou masquer un commentaire ; la note reste comptée. Toutes les formules.
- Le message « Remercier le client » contient maintenant le lien pour donner son avis.
- Page d'accueil (9 cartes), Conditions et Confidentialité mises à jour.

## 2026-12-27 : lot 6, être payé et livré sans mauvaise surprise

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| N° de transaction Mobile Money | fait | — | un client tape souvent son numéro de téléphone : refusé, avec un exemple de SMS inventé pour montrer où regarder |
| Fiche course (`/course/{jeton}`) | fait | liste de livreurs enregistrés | la page montre un nom, un numéro et une adresse sans connexion : lien de 32 caractères, éteint à la livraison, à l'annulation, au changement de livreur et après 7 jours |
| Relancer | fait | — | — |

- **N° de transaction obligatoire** pour Orange Money et MTN (facultatif pour un virement), montré en gros au commerçant, ajouté au message WhatsApp et à l'alerte « Paiement à vérifier ». Le même numéro sur deux commandes de la boutique : le commerçant est averti. Il ne supprime pas la fraude, il permet de vérifier en quelques secondes.
- **Livreur** : un bouton ouvre WhatsApp avec l'adresse, le numéro du client et le montant à encaisser. Le livreur touche « J'ai livré » ou signale un problème ; le commerçant reçoit une alerte. L'argent n'est jamais marqué « payé » par le livreur. Colis refusé : un bouton demande à ce client de payer d'abord la prochaine fois.
- **Relancer** : filtre « À relancer » et ligne sur l'Accueil pour les commandes jamais envoyées sur WhatsApp.
- Page Confidentialité mise à jour (livreur, n° de transaction).

## 2026-12-27 : lot 5, une vitrine qui ressemble à une vraie boutique

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| Logo et photo de couverture (Réglages > Boutique) | fait | recadrer à la main | un logo large ne doit jamais être coupé : il est posé entier sur un carré blanc |
| Vitrine, facture, page de commande, menu, image de statut | fait | — | sans logo, l'initiale reste affichée |
| Page d'accueil avec photos | fait | — | rester léger : 47 Ko pour la photo du haut sur téléphone, les autres chargées en descendant |

- **Photos** : 4 scènes (commerçante, client, vendeur, livreur) créées avec une IA dans le Canva de Mohamed. Personnes fictives, aucune marque ; le pied de page le dit, et un test vérifie cette mention et le poids de chaque image (moins de 100 Ko).
- Captures refaites avec une vraie vitrine garnie (photos, logo, couverture) ; emojis remplacés par des icônes.
- Aperçu WhatsApp du lien de la boutique : la couverture, sinon la première photo de produit.
- Remplacer ou retirer une image efface l'ancien fichier ; supprimer le compte efface tout.
- 172 tests (1 583 vérifications), sur SQLite et MariaDB. **Piège** : lancer les deux séries en même temps mélange leurs fichiers d'essai ; donner un `TEST_TOKEN` différent à chacune.

## 2026-10-28 (soir) : alerte « nouvelle commande » sur les appareils du commerçant

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| S09 Accueil : alertes | fait | réglage par type d'alerte (une seule pour l'instant : nouvelle commande) | iPhone : alertes seulement depuis l'app ajoutée à l'écran d'accueil (iOS 16.4 et plus) et chiffrement `aes128gcm` obligatoire ; Chromium sans service de notifications en test, d'où un faux service local pour vérifier l'envoi réel |

- Avant, le commerçant n'était prévenu que si le client appuyait sur « Envoyer » dans WhatsApp. Maintenant, chaque commande passée par un client envoie une notification sur ses appareils : « Nouvelle commande · 350 000 GNF », « N° 12 de Mariama ». Toucher la notification ouvre la commande.
- Notifications web (gratuites, sans Meta ni SMS), bibliothèque `minishlink/web-push` 11. Accueil : carte « Soyez prévenu de chaque commande » avec un bouton « Activer les alertes ». Une alerte d'essai part tout de suite, avec aussi un bouton « Envoyer une alerte d'essai » et un bouton « Désactiver ». Messages adaptés aux cas suivants : iPhone sans app installée, alertes bloquées, navigateur incompatible.
- Table `push_subscriptions` (migration `2026_10_28_000002`), une ligne par appareil, indexée par l'empreinte de l'adresse d'envoi. Un appareil passé à un autre compte ne prévient que le dernier. Les appareils qui refusent (404 ou 410) sont oubliés au premier envoi.
- Clés VAPID : variables `WANLLAN_VAPID_PUBLIC` et `WANLLAN_VAPID_PRIVATE` si présentes. Sinon, une paire est créée au premier besoin et gardée dans `storage/app/private/vapid.json` (dossier partagé entre les versions du serveur, jamais dans Git). Les tests utilisent une paire d'essai (`phpunit.xml`).
- Envoi après la réponse (`defer`) : le client n'attend pas. Délai maximal de 5 s. Une panne du service d'envoi ne bloque jamais la commande. Les commandes saisies à la main par le commerçant ne déclenchent pas d'alerte.
- 9 tests (`OrderAlertTest`, avec un faux service d'envoi). Envoi réel vérifié contre un faux service local : chiffrement `aes128gcm`, signature VAPID, appareil refusé oublié.
- **Première mise en ligne refusée par le serveur** (le site est resté sur la version précédente). Un ancien test vérifiait que l'Accueil ne contenait nulle part « 77 » (les visites d'une autre boutique). La carte des alertes ajoute à la page un jeton tiré au hasard, qui contenait « 77 » sur le serveur. Le test cherche maintenant dans le texte visible seulement, sans les scripts. Il est passé 40 fois de suite, et la procédure du serveur a été rejouée trois fois sur une copie neuve du code (tests avec une `APP_KEY` au hasard, installation sans les outils de test, migration MariaDB, mise en cache).

## 2026-10-28 (suite) : mot de passe oublié, sans SMS ni e-mail

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| S10 mot de passe oublié | fait | envoi automatique (il faudrait un SMS payant ou l'API WhatsApp de Meta) | prouver que la demande vient du propriétaire sans SMS : le lien part toujours vers le WhatsApp du numéro du compte, quel que soit le numéro qui a demandé |

- Connexion : lien « Mot de passe oublié ? » vers `/mot-de-passe-oublie`. Le commerçant entre son numéro et WhatsApp s'ouvre vers le support avec un message prêt. La réponse est la même que le numéro ait un compte ou non.
- Gestion, fiche boutique : « Créer un lien de mot de passe » prépare un message WhatsApp vers le numéro du compte, avec un lien `/nouveau-mot-de-passe/{jeton}` valable 1 heure et une seule fois. Un nouveau lien annule le précédent. Action notée dans l'historique.
- Seule l'empreinte SHA-256 du jeton est enregistrée (`users.password_reset_hash`, migration `2026_10_28_000001`). Ouvrir le lien ne l'use pas, car WhatsApp le visite pour l'aperçu ; seul l'envoi du nouveau mot de passe l'use.
- Après le changement : connexion automatique, « rester connecté » des autres appareils annulé, sessions des autres appareils fermées (sessions en base).
- Secours en ligne de commande pour un compte sans boutique ou un membre de l'équipe : `artisan wanllan:mot-de-passe <numéro>`.
- `mot-de-passe-oublie` et `nouveau-mot-de-passe` ne peuvent pas devenir des liens de boutique.
- 8 tests (`PasswordResetTest`), migration aller-retour vérifiée sur MariaDB.

## 2026-10-28 : retours de Mohamed pendant la bêta (connexion, déconnexion, retour à son espace)

- Sur la page d'inscription, le lien « Se connecter » était tout en bas, sous le formulaire. Sur téléphone, un commerçant qui a déjà un compte ne le voyait pas. Il est maintenant en haut à droite, comme sur la page d'accueil. Le lien du bas reste.
- Numéro déjà inscrit : le message devient « Ce numéro a déjà un compte Wanllan. », suivi d'un lien « Se connecter ».
- Après une erreur, le numéro revenait sous la forme 224620… derrière le « +224 » du champ. Il revient maintenant sans l'indicatif, comme au checkout.
- **Compte créé par erreur** (le commerçant a déjà une boutique avec un autre numéro) : il arrivait sur « Votre boutique » sans pouvoir en sortir, car la page de connexion le renvoyait là. Un bouton « Se déconnecter » est maintenant en haut à droite de cette page.
- 4 tests (`AuthPagesTest`). Vérifié dans Chromium à 320, 360 et 1280 px.
- **Vitrine vue par son commerçant** : dans l'app installée sur ordinateur, « Voir ma boutique » ouvre une fenêtre sans bouton « retour ». Le commerçant connecté voit maintenant en haut de sa propre vitrine une barre « Retour à mon espace » (et « Vue client »). Si la vitrine a été ouverte depuis son espace, le lien referme la fenêtre ; sinon il mène à son Accueil. Les clients et les autres commerçants ne voient pas cette barre (3 tests, `StoreOwnerBarTest`).

## 2026-10-22 : suppléments payants (ex. flocage)

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| S15 produit : suppléments | fait | — | une clé par supplément, gardée quand le commerçant le renomme : les paniers en cours y font référence ; une clé inconnue envoyée par le formulaire est remplacée |
| S02 fiche produit | fait | — | prix qui suit le choix et les suppléments cochés ; le champ « texte » n'apparaît que sous la case cochée, mais reste visible sans JavaScript |
| S03 panier | fait | — | le panier change de structure : une ligne = choix + suppléments + texte (deux maillots L avec deux noms = deux lignes). Les paniers ouverts avant la mise à jour (ancien format) restent valables. Le stock se compte par taille sur toutes les lignes |

- **Suppléments payants** : jusqu'à 10 par produit (nom, prix, texte à demander au client, ex. « Nom et numéro au dos »). Le client les coche sur la fiche ; le prix s'ajoute à l'article ; le texte est obligatoire quand il est demandé.
- Copiés sur la commande (nom, prix, texte) : un changement de prix plus tard ne touche pas les commandes passées. Visibles dans le panier, la commande, le message WhatsApp, la facture client, la fiche commande, la facture imprimable et l'export.
- Un supplément retiré par le commerçant disparaît des paniers en cours (avec son prix) ; le prix vient toujours de la base.
- Migration `2026_10_20_000001` : `products.addons` et `order_items.options` (JSON). Le contrôle `line_total = unit_price × quantity` reste vrai : le prix unitaire inclut les suppléments.
- La commande saisie à la main ne propose pas les suppléments : le commerçant met le prix négocié et précise dans la note interne.
- Relecture (2 relecteurs : prix et panier, affichage, écrans, non-régression), 8 points confirmés, tous corrigés :
  - **le plus grave** : avec 8 maillots floqués et de longs noms, le lien WhatsApp dépassait la taille d'en-tête qu'accepte nginx (4 Ko) et l'envoi donnait une erreur 502. Le risque existait déjà avec 3 longues réponses et une longue adresse. Le message est maintenant limité à 2 000 octets une fois encodé : moins d'articles listés (« … et N autre(s) article(s) »), puis réponses et adresse raccourcies ; le lien de la facture garde tout le détail ;
  - après une erreur, la fiche revient sur la taille choisie avec son prix, son maximum et son badge de stock ;
  - un texte tapé sans cocher la case est signalé (sans JavaScript) ou n'est pas envoyé (avec) ;
  - un supplément qui demande un texte ajouté après la mise au panier sort de la ligne ;
  - un texte en UTF-8 invalide ne contourne plus le texte obligatoire ;
  - les lignes d'un produit masqué ne bloquent plus le panier « plein ».

## 2026-10-18 (soir) : application installable, image pour le statut, export

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| App installable | fait | notifications push | Laravel donne une variable `$app` à toutes les vues : une option de mise en page du même nom activait l'installation sur la vitrine des clients. Renommée `installable`, avec un test |
| S22 partager : image de statut | fait | — | image dessinée avec GD et la police Inter livrée avec l'app ; prix « À partir de … » réduit jusqu'à tenir sur une ligne |
| S12 commandes : export | fait | — | Excel en français : point-virgule, BOM UTF-8, téléphone sans « + » (sinon lu comme une formule) ; nom ou note d'un client qui commence par `=` neutralisé |

- **Wanllan sur l'écran d'accueil** : l'espace commerçant s'installe comme une application (icône, plein écran, ouverture sur l'Accueil). Bandeau « Installer » sur l'Accueil quand le téléphone le propose, « Plus tard » retenu. Sans réseau, une page « Pas de connexion » avec « Réessayer » au lieu de l'erreur du navigateur. Rien n'est gardé hors ligne : les commandes sont toujours à jour. La vitrine des clients n'est pas concernée.
- **Image pour le statut WhatsApp et TikTok** (Partager, section 4) : 1080 × 1920, la boutique avec 4 produits, ou un produit seul (photo, prix, choix), le lien et un QR code étiqueté WhatsApp, les moyens de paiement. Seuls les produits visibles.
- **Exporter (Excel)** sur la liste des commandes : un fichier CSV avec les filtres affichés (onglet et paiement), 18 colonnes (date à l'heure de Conakry, articles, montants en nombres pour les sommes, source, réponses, notes).
- Vérifié dans Chromium à 320, 360 et 1200 px (aucun débordement, aucune erreur JavaScript) ; page hors connexion contrôlée en arrêtant vraiment le serveur.
- Revue (export, image, application) : rien à corriger sur l'export. Image : emoji et drapeaux dessinés en carrés « NO GLYPH » (retirés), mot très long qui sortait de l'image (coupé avec « … »), produits épuisés mis en avant (placés après ceux en vente), « Dès » manquant devant les prix variables, QR code compté « WhatsApp » au lieu de « QR code ». Application : le serveur ne connaît pas le type `.webmanifest`, le manifeste devient `manifest.json`.

## 2026-10-18 (suite) : commandes, messages, saisie, réglages « Commande »

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| S12 commandes | fait | — | cases à cocher hors du formulaire (`form="bulk"`) pour garder une seule liste qui devient un tableau à 1200 px ; une action en masse ne fait jamais reculer une commande |
| S13 détail | fait | — | messages WhatsApp prêts selon l'état : paiement partiel (on ne connaît pas le montant reçu, donc « le reste du montant »), livrée mais pas payée, capture à vérifier |
| Facture imprimable | fait | — | lignes et totaux qui ne se coupent pas entre deux pages A4 ; QR code de suivi intégré en image |
| S21 commande manuelle | fait | — | même numérotation, même fiche client, même stock que la vitrine (`OrderPlacer::persist` partagé) ; prix négocié par ligne |
| Réglages > Commande | fait | — | horaires à l'heure de Conakry ; par défaut les commandes restent possibles quand c'est fermé, avec un mot au client |

- **Commandes** : actions en masse (confirmer, terminer, annuler avec remise du stock, payée, prête, en livraison, livrée), tableau sur grand écran, retour en page 1 après l'action.
- **Fiche commande** : messages WhatsApp en un clic (confirmation, rappel du paiement, paiement reçu, prête ou en route, merci, facture, annulation), facture imprimable ou en PDF avec QR code.
- **Nouvelle commande** à la main (téléphone, message, comptoir), note interne.
- **Questions au client** (ex. point de repère), facultatives ou obligatoires ; réponses dans WhatsApp, la facture et la commande.
- **Horaires d'ouverture** par jour ; la vitrine dit « Ouvert jusqu'à 20 h » ou « Fermé · ouvre demain à 8 h ».
- **Pas fait (choix)** : vrais suppléments payants, faits le 22 octobre (voir plus haut).
- Revue adversariale des actions en masse, messages et facture : 4 angles, chaque point contre-vérifié ; points confirmés corrigés (paiement partiel, actions qui reculaient, colonne Client écrasée à 1200 px, facture qui débordait à 360 px, salutation « Bonjour El »).
- **Bug ancien corrigé** : la pagination affichait « pagination.next » en production (pas de fichiers de langue français). Ajout de `lang/fr/pagination.php`, `lang/fr/validation.php` (dont « fichier trop lourd » pour les photos de plus de 10 Mo) et `lang/fr.json`.
- Deuxième revue (saisie manuelle, questions, horaires, QR) : adresse liée au mode de livraison, moyen de paiement sans numéro refusé, page client d'une vente au comptoir, réponses jamais rangées sous une question modifiée, panier et commande qui disent quand la boutique rouvre, fermeture à minuit, cases qui restaient cochées après une erreur, débordements à 320 px (lien de suivi, lien Google Maps en repère). Pages contrôlées à 320, 360, 1200 et 1366 px : aucun débordement, aucune erreur JavaScript.

## 2026-10-18 : Accueil, le poste de pilotage du commerçant

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| Accueil (`/admin`) | fait | — | chaque nombre « à faire » doit ouvrir une liste qui affiche le même nombre : les filtres de la liste Commandes excluent maintenant les commandes annulées pour « à vérifier », « non payées » et « à la livraison » |
| Bien démarrer | fait | — | étapes cochées d'après les vraies données ; une commande d'essai annulée ne fait pas quitter le guide |
| Menu à 5 onglets | fait | — | « Commandes » coupé sur les écrans de 320 à 360 px : lettres resserrées sur ces écrans |

- **À faire maintenant** : paiements à vérifier, commandes en attente (depuis plus de 2 jours, ou WhatsApp jamais ouvert), argent à encaisser à la livraison, stock bas par taille / couleur.
- **Vos ventes** sur aujourd'hui, 7 jours ou 30 jours (jours de Conakry) : commandes, visites, déjà payé / pas encore payé, valeur des commandes, barres par jour, réseau qui apporte le plus de commandes. Hors commandes annulées et remboursées, même règle que la page Partager.
- **Dernières commandes** et **Ce qui se vend** (3 produits, en quantités).
- 8 requêtes par affichage, toutes limitées à la boutique, sans JavaScript.
- Revue adversariale (5 angles : chiffres, SQL, affichage, régressions, sécurité ; chaque point vérifié par un second relecteur) : 13 points confirmés, tous corrigés. Les principaux : une commande d'essai annulée cochait « Partagez votre lien » ; à égalité, un seul réseau était nommé ; la page Partager ne suivait pas la période de l'Accueil ; la grille à 3 colonnes débordait entre 960 et 1200 px (elle n'apparaît plus qu'à partir de 1200 px, nouveau point de rupture `xl`) ; « Ouvrir ma boutique » pouvait la refermer sur un double appui ; 3 tests ne vérifiaient rien.

**Bug corrigé (en production depuis le 17 octobre)** : la colonne `payment_status` faisait 12 caractères, mais « partially_paid » en fait 14. Sur MySQL, choisir « Payée en partie » sur une commande donnait une page d'erreur. SQLite (tests) ne vérifie pas la longueur, d'où le passage inaperçu. Migration `2026_10_19_000001` : colonne portée à 20 caractères. Les tests de l'Accueil tournent aussi sur MariaDB.

## 2026-10-16 : étape 2

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| S15 produit | fait | réordonner les photos | variantes : garder les ids pour ne pas casser les commandes, journaliser chaque changement de stock |
| S02 fiche produit | fait | — | photos en défilement natif, prix et stock qui suivent la taille choisie |
| S05 preuve de paiement | fait | — | captures sur disque privé, servies uniquement au commerçant de la boutique |
| S12 commandes | fait | actions en masse | — |
| S13 détail | fait | note interne | — |
| S16 catégories | fait | — | — |
| S17 clients | fait | — | — |
| S18 livraison | fait | horaires de livraison | — |
| S20 boutique | partiel | horaires d'ouverture, logo | — |
| S22 partager | fait | — | message d'accueil : le lien était figé dans le texte enregistré ; remplacé par un repère `{lien}` complété à la copie |

**Bug corrigé** : les limites anti-abus (`throttle:10,1`…) partageaient un seul compteur par IP pour toutes les routes. Un client qui ajoutait une dizaine d'articles se faisait bloquer (429) à la commande ou à l'envoi de la capture. Chaque route a maintenant son propre limiteur nommé, avec un test de non-régression.

**Ce qui reste (should / could)** : questions personnalisées au checkout, actions en masse, commande manuelle, reçu WhatsApp au client, carnet de crédit, rapport du jour, horaires, plusieurs boutiques par compte.

## 2026-10-15 : tranche verticale

| écran | état | ce qui manque | plus dur que prévu |
| --- | --- | --- | --- |
| S10 inscription / connexion | fait | réinitialisation du mot de passe (support WhatsApp en V1) | relation « boutique » mise en cache sur l'utilisateur : le middleware relit la boutique à chaque requête |
| S11 création de boutique | fait | logo | — |
| S01 vitrine | fait | photos produits | — |
| S02 fiche produit | partiel | photos, choix de variante côté admin | — |
| S03 panier | fait | — | — |
| S04 commande | fait | questions personnalisées | masquer le paiement à la livraison selon le mode choisi, sans framework JS |
| S05 instructions de paiement | partiel | envoi de la capture dans l'app (le client l'envoie sur WhatsApp en attendant) | — |
| S06 envoi WhatsApp | fait | — | message court + lien de facture pour rester sous les limites des liens wa.me |
| S07 facture | fait | — | — |
| S12 liste des commandes | partiel | filtre par paiement, actions en masse | — |
| S13 détail commande | fait | note interne, numéro de suivi | — |
| S14 / S15 produits | partiel | photos, variantes multiples | — |
| S19 paiements | fait | — | interdire de couper le dernier moyen de paiement actif |
| S16, S17, S18, S20, S21, S22 | à faire | étape 2 | — |

**Paiement à la livraison (demande de Mohamed)** : activable / bloquable, plafond, règle par mode de livraison, blocage par client. Les quatre règles sont appliquées et testées côté serveur ; les écrans S18 (case par mode de livraison) et S17 (bouton par client) arrivent à l'étape 2.

Captures : `replica/clone-screens/` (390 px, rendu ×2).
