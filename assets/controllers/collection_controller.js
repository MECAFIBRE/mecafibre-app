import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Ajoute et retire des lignes dans un champ CollectionType. */
export default class extends Controller {
    static targets = ['lignes', 'ligne', 'modele'];
    static values = { index: Number };

    ajouter() {
        this.lignesTarget.insertAdjacentHTML('beforeend', this.modeleTarget.innerHTML.replaceAll('__name__', this.indexValue++));
        this.ligneTargets.at(-1).querySelector('input').focus();
    }

    retirer({ currentTarget }) {
        currentTarget.closest('[data-collection-target="ligne"]').remove();
    }
}
