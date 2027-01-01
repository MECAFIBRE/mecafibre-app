# Tickets d'intervention

Trois écrans : `/admin/tickets` et `/admin/planning` pour le bureau, `/atelier` pour la tablette de l'atelier.

## Installer

    composer install
    php bin/console doctrine:migrations:migrate
    php bin/console app:utilisateur:creer vous@exemple.fr "Prénom Nom"
    php bin/console app:utilisateur:creer tablette@exemple.fr "Tablette atelier" --atelier

Les deux comptes se connectent sur `/admin/connexion`. Sur la tablette, cochez « Rester connecté ».
Ajoutez ensuite l'équipe dans `/admin/equipe`.

Pour essayer avec des données fictives, en développement seulement :

    php bin/console app:demo:charger

## Comment ça marche

- Les statuts et les passages autorisés sont dans `config/packages/workflow.yaml`.
- `App\Service\GestionTickets` applique chaque changement et écrit l'historique. Passez toujours par ce service.
- `App\Service\Planning` compte de 8 h à 18 h, du lundi au vendredi, 8 heures par jour au plus, sans les jours fériés.
- Un ticket terminé ou en stand-by libère son créneau.
- Un ticket glissé sur le planning garde son heure si elle est libre, sinon il prend la première heure libre du jour.
- Le compte de la tablette (`ROLE_ATELIER`) n'a pas accès à `/admin`.

## Manutentions

`/admin/manutentions` garde les mises à terre et à flot. `App\Service\Manutentions` les place dans le planning, sans occuper le temps d'une personne.
Le planning s'arrête au vendredi : les mouvements du week-end sont écrits sous le calendrier.

## Brancher le site public

Dans le contrôleur du formulaire public, remplissez un `Ticket`, validez-le, puis :

    $gestionTickets->creer($ticket, 'Site', 'Demande reçue depuis le site');

L'envoi de photos et les emails au client ne sont pas encore faits.
