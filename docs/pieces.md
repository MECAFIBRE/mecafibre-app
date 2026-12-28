# Pièces détachées

- `/admin/pieces` : ajouter, modifier, masquer, marquer épuisée, supprimer. Une photo par pièce.
- `/pieces` : la page publique, avec recherche et filtres, et une fiche par pièce. Une pièce épuisée reste visible, après les autres.

Pour essayer en développement : `php bin/console app:demo:pieces`

## Mise en ligne

- Les photos sont dans `public/photos/pieces`. Les mêmes précautions que pour les bateaux s'appliquent, voir `docs/bateaux.md`.
- Pour remplacer l'ancienne page, avec nginx : `location = /fr/Pieces.dc.html { return 301 /pieces; }`

## Images des bandeaux

`assets/images/bandeau-pieces.jpg` (Val Vesa) et `bandeau-bateaux.jpg` (Ivan Jurilj) viennent d'Unsplash, sous licence Unsplash.
Remplacez-les par des photos de l'atelier en gardant les mêmes noms de fichier.
