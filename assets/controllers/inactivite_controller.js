import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Tablette partagée : retour au choix du prénom après deux minutes sans toucher l'écran. */
export default class extends Controller {
    static values = { url: String, delai: { type: Number, default: 120000 } };

    connect() {
        this.relancer = () => {
            clearTimeout(this.minuteur);
            this.minuteur = setTimeout(() => this.revenir(), this.delaiValue);
        };
        this.evenements = ['pointerdown', 'keydown', 'input'];
        this.evenements.forEach((nom) => document.addEventListener(nom, this.relancer));
        this.relancer();
    }

    disconnect() {
        clearTimeout(this.minuteur);
        this.evenements.forEach((nom) => document.removeEventListener(nom, this.relancer));
    }

    revenir() {
        // Une note commencée n'est jamais perdue
        if (this.element.querySelector('textarea')?.value.trim()) {
            return;
        }

        // Sans réseau, changer de page n'afficherait qu'une erreur du navigateur
        if (!navigator.onLine) {
            this.relancer();

            return;
        }

        window.location.href = this.urlValue;
    }
}
