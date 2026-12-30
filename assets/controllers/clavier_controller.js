import { Controller } from '@hotwired/stimulus';

const LONGUEUR = 4;

/** Pavé numérique du pointage : sur une tablette d'atelier, on tape avec des gants. */
export default class extends Controller {
    static targets = ['champ'];

    taper({ params }) {
        if (this.champTarget.value.length >= LONGUEUR) {
            return;
        }

        this.champTarget.value += params.chiffre;

        // Le code complet part tout seul : un appui de moins pour le salarié
        if (this.champTarget.value.length === LONGUEUR) {
            this.element.requestSubmit();
        }
    }

    effacer() {
        this.champTarget.value = '';
        this.champTarget.focus();
    }
}
