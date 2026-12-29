# Site public

| Page | Adresse | Où modifier le contenu |
| --- | --- | --- |
| Accueil | `/` | `templates/site/accueil.html.twig` |
| Activités | `/activites` | `src/Site/Activites.php` |
| Une activité | `/activites/mecanique-bateau` et les autres | `src/Site/Activites.php` |
| Bateaux à vendre | `/bateaux-a-vendre` | admin, « Bateaux à vendre » |
| Pièces | `/pieces` | admin, « Pièces » |
| Actualités | `/actualites` | admin, « Actualités » |
| Contact | `/contact` | `templates/site/contact.html.twig` |
| Mentions légales, confidentialité, cookies | `/mentions-legales`, `/confidentialite`, `/cookies` | `templates/site/legal/` |

Les adresses de l'ancien site (`/fr/Accueil.dc.html` et les autres) redirigent vers les nouvelles.

## Demandes des clients

- « Une intervention » crée un ticket, avec l'événement « Demande reçue depuis le site ». Le client arrive sur sa page de suivi, `/suivi/{clé secrète}`.
- « Un devis » et « Un conseil ou une pièce » arrivent dans l'admin, « Demandes ». Le bouton « Créer un ticket » reprend les coordonnées et classe la demande.
- Les photos vont dans `photos-clients/`, hors de `public/`. L'atelier voit celles des tickets, l'admin les voit toutes.
- Le formulaire accepte 8 envois par quart d'heure et par adresse IP (`config/packages/rate_limiter.yaml`). Un champ caché écarte les robots.

La politique de confidentialité annonce douze mois de conservation pour les demandes sans suite : supprimez-les depuis l'admin.

## Emails

Chaque demande envoie un message à l'atelier (`courriel_atelier` dans `config/services.yaml`) et un accusé de réception au client.
Rien ne part tant que `MAILER_DSN` vaut `null://null`. Si l'envoi échoue, la demande est quand même enregistrée et l'erreur est dans les logs.

## Installation

```
composer install
php bin/console doctrine:migrations:migrate
php bin/console app:articles:importer
```

`app:articles:importer` reprend les cinq articles de l'ancien site. Le relancer n'écrase rien.
En développement, `app:demo:bateaux`, `app:demo:pieces` et `app:demo:charger` ajoutent des exemples.

Pour essayer sans nginx : `php -S 0.0.0.0:8000 -t public bin/serveur.php`

## Mise en ligne

`bash deploiement/preparer.sh` fabrique `var/mecafibre-prod.tar.gz` à partir du dernier commit. Sur le serveur :

```
tar xzf mecafibre-prod.tar.gz
sudo bash mecafibre-prod/installer.sh
```

- Le même script installe puis met à jour. Le site est dans `/var/www/mecafibre-app`, la base dans `/var/lib/mecafibre`, les sauvegardes de chaque nuit dans `/var/backups/mecafibre`.
- Les réglages sont dans `/var/www/mecafibre-app/.env.local`, `MAILER_DSN` compris.
- Le site est caché aux moteurs de recherche tant que la ligne `X-Robots-Tag` est dans `/etc/nginx/sites-available/mecafibre.com`.
- Derrière un proxy, réglez `trusted_proxies` : sinon la limite d'envois compte tous les visiteurs ensemble.
- Complétez les pages légales. Ce qui manque s'affiche en haut de page quand vous êtes connecté à l'admin.

## Référencement

- `/sitemap.xml` se met à jour tout seul avec les bateaux, les pièces et les articles visibles. `/robots.txt` écarte l'admin et l'atelier.
- Chaque page a son titre, son résumé, son adresse canonique et son image de partage : blocs `title`, `description`, `adresse` et `image` de `templates/site/base.html.twig`.
- Les données schema.org sont dans `src/Twig/DonneesStructureesExtension.php`. Changez-y aussi l'adresse, le téléphone et les horaires s'ils bougent.
- Les listes filtrées portent `noindex` : seule la liste complète va dans Google.

## Photos

Les images de `assets/images/site/` et `donnees/photos/` viennent d'Unsplash. Remplacez-les par des photos de l'atelier, puis retirez les crédits des mentions légales. Chaque image du site a deux tailles, à fabriquer ainsi :

```
convert photo.jpg -strip -resize 1800x -quality 76 assets/images/site/port.webp
convert photo.jpg -strip -resize 900x -quality 74 assets/images/site/port-petit.webp
```

Pour les photos d'activité (`a-*.webp`), les largeurs sont 1000 et 600.
