import { Controller } from '@hotwired/stimulus';

const MEMOIRE = 'carte-acceptee';

/**
 * Charge la carte Google seulement après l'accord du visiteur. Google dépose des traceurs,
 * que la CNIL interdit de poser avant le consentement, donc l'iframe n'existe pas tant que
 * personne n'a cliqué. L'accord est retenu pour les visites suivantes.
 */
export default class extends Controller {
    static targets = ['invite', 'cadre'];
    static values = { url: String, titre: String };

    connect() {
        if (this.memorise()) {
            this.afficher();
        }
    }

    accepter() {
        try {
            localStorage.setItem(MEMOIRE, '1');
        } catch {
            // Navigation privée ou stockage bloqué : la carte s'affiche quand même pour cette visite.
        }

        this.afficher();
    }

    afficher() {
        if (this.cadreTarget.querySelector('iframe')) {
            return;
        }

        const cadre = document.createElement('iframe');
        cadre.src = this.urlValue;
        cadre.title = this.titreValue;
        cadre.loading = 'lazy';
        cadre.referrerPolicy = 'no-referrer-when-downgrade';

        this.cadreTarget.append(cadre);
        this.inviteTarget.hidden = true;
    }

    memorise() {
        try {
            return localStorage.getItem(MEMOIRE) === '1';
        } catch {
            return false;
        }
    }
}
