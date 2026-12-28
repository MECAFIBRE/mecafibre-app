# Bateaux à vendre

- `/admin/bateaux` : ajouter, modifier, masquer, marquer vendu, supprimer, gérer les photos.
- `/bateaux-a-vendre` : la page publique et une fiche par bateau. Elle lit la base, donc un changement est visible aussitôt.

Pour essayer en développement : `php bin/console app:demo:bateaux`

## Mise en ligne

- Les photos sont dans `public/photos/bateaux`. Ce dossier n'est pas dans git : gardez-le d'un déploiement à l'autre, sauvegardez-le, et laissez PHP y écrire.
