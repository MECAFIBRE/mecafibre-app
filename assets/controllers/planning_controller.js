import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Glisser un ticket vers un autre jour ou une autre personne. Le serveur vérifie, puis enregistre. */
export default class extends Controller {
    static targets = ['formulaire'];

    prendre(event) {
        this.ticket = event.target.closest?.('[data-deplacer]');

        if (this.ticket) {
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', this.ticket.href);
            this.ticket.classList.add('glisse');
        }
    }

    survoler(event) {
        const jour = this.ticket && event.target.closest('td[data-jour]');
        this.marquer(jour);

        if (jour) {
            event.preventDefault();
        }
    }

    poser(event) {
        const jour = this.ticket && event.target.closest('td[data-jour]');

        if (!jour) {
            return;
        }

        event.preventDefault();

        if (jour !== this.ticket.closest('td')) {
            const champs = this.formulaireTarget.elements;
            champs.jour.value = jour.dataset.jour;
            champs.vers.value = jour.dataset.personne ?? '';
            champs.de.value = this.ticket.closest('td')?.dataset.personne ?? '';
            this.formulaireTarget.action = this.ticket.dataset.deplacer;
            this.formulaireTarget.requestSubmit();
        }

        this.lacher();
    }

    lacher() {
        this.ticket?.classList.remove('glisse');
        this.ticket = null;
        this.marquer(null);
    }

    marquer(jour) {
        if (jour !== this.survole) {
            this.survole?.classList.remove('depot');
            jour?.classList.add('depot');
            this.survole = jour;
        }
    }
}
