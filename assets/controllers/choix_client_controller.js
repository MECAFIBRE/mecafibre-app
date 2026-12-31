import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Champ de recherche avec liste : le client choisi recharge le formulaire prérempli. */
export default class extends Controller {
    static targets = ['texte', 'client', 'option'];

    connect() {
        this.actuel = this.clientTarget.value;
    }

    /** Un choix dans la liste arrive d'un coup, une saisie au clavier lettre par lettre. */
    saisir(evenement) {
        if (evenement.inputType !== 'insertText' && !evenement.inputType?.startsWith('delete')) {
            this.choisir();
        }
    }

    /** Entrée prend le seul client qui correspond à la saisie. */
    valider(evenement) {
        evenement.preventDefault();
        const texte = this.texteTarget.value.trim().toLowerCase();
        const trouves = this.optionTargets.filter((o) => o.value.toLowerCase().includes(texte));

        if (texte !== '' && trouves.length === 1) {
            this.texteTarget.value = trouves[0].value;
        }

        this.choisir();
    }

    choisir() {
        const texte = this.texteTarget.value.trim();
        const option = this.optionTargets.find((o) => o.value === texte);

        // Un nom tapé à moitié n'est pas un choix
        if (!option && texte !== '') {
            return;
        }

        const id = option?.dataset.id ?? '';

        if (id !== this.actuel) {
            this.actuel = id;
            this.clientTarget.value = id;
            this.element.requestSubmit();
        }
    }
}
