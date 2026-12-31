# Vidéos démo de Wanllan (téléphone en 3D, voix off)

Trois vidéos verticales 1080 × 1920, 30 images par seconde, prêtes pour WhatsApp, TikTok et Facebook.

| Vidéo (durée) | Pour qui | À publier ? |
| --- | --- | --- |
| `wanllan-client.mp4` (69 s) | Les clients : comment commander | Oui |
| `wanllan-vendeur.mp4` (74 s) | Les commerçants : comment vendre | Oui, c'est la vidéo de prospection |
| `wanllan-administration.mp4` (65 s) | L'équipe : l'espace Gestion | Non, usage interne |

## Ce qu'on voit

- Les vrais écrans de l'application, filmés sur une base de démonstration.
- Les boutiques, les noms, les numéros et les avis sont **fictifs**. C'est écrit au début et à la fin de chaque vidéo : ne pas les présenter comme de vrais clients.
- La fiche produit écrite par l'IA n'apparaît pas, parce qu'elle est encore éteinte. Quand elle sera ouverte, ajouter une scène `v11` dans `textes.json` et `tournage.mjs`.

## Voix et musique : droits

- Voix inventées à partir d'une description écrite, avec **Qwen3-TTS** (licence Apache 2.0, usage commercial permis). Aucune voix d'une vraie personne n'est copiée. Voix de synthèse : si TikTok ou Facebook demande si le contenu est créé avec une IA, répondre oui.
- Musique et petits sons composés par `source/son.py` : aucun droit d'auteur.

## Refaire une vidéo

Dans `source/`, avec le site lancé sur la base de démonstration (port 8140) :

1. `textes.json` : le texte dit par la voix (« Ouallane » se lit Wanllan), les titres, les sous-titres.
2. `dire.py` : fabrique la voix (environ 1 minute par phrase sans carte graphique) ; `controle.py` la vérifie par transcription.
3. `tournage.mjs` (avec `rec.mjs`) : filme les écrans.
4. `plan.py` puis `monter.sh client` : la voix fixe la durée des scènes, `scene3d.html` dessine le téléphone, `son.py` ajoute la musique, `alleger.sh` sort un fichier de moins de 16 Mo ; `ecoute.py` vérifie que la voix reste claire.
