# Pièces détachées

- `/admin/pieces` : ajouter, modifier, masquer, marquer épuisée, supprimer. Plusieurs photos par pièce, la première est celle de la liste. Les caractéristiques sont libres.
- `/pieces` : la page publique, avec recherche et filtres, et une fiche par pièce. Une pièce épuisée reste visible, après les autres.

Pour essayer en développement : `php bin/console app:demo:pieces`

## Mise en ligne

- Les photos sont dans `public/photos/pieces`. Les mêmes précautions que pour les bateaux s'appliquent, voir `docs/bateaux.md`.
