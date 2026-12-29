import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Affiche qui est libre pour la date et la durée saisies. Le serveur revérifie à l'enregistrement. */
export default class extends Controller {
    static targets = ['heures', 'debut', 'etat'];
    static values = { url: String };

    connect() {
        this.charger();
    }

    disconnect() {
        this.requete?.abort();
    }

    async charger() {
        this.requete?.abort();

        if (!this.heuresTarget.value || !this.debutTarget.value) {
            return;
        }

        this.requete = new AbortController();
        const parametres = new URLSearchParams({ debut: this.debutTarget.value, heures: this.heuresTarget.value });

        try {
            const reponse = await fetch(`${this.urlValue}?${parametres}`, { signal: this.requete.signal });
            const page = new DOMParser().parseFromString(reponse.ok ? await reponse.text() : '', 'text/html');

            this.etatTargets.forEach((etat) => {
                const nouveau = page.querySelector(`[data-intervenant="${etat.dataset.intervenant}"]`);
                etat.replaceChildren(...(nouveau ? nouveau.childNodes : []));
            });
        } catch (erreur) {
            if (erreur.name !== 'AbortError') {
                throw erreur;
            }
        }
    }
}
