import { Controller } from '@hotwired/stimulus';

const CLE = 'admin-chemin';

/** Le bouton « Retour » ramène à la page d'où l'on vient, avec ses filtres. À défaut, son lien mène à la page au-dessus. */
export default class extends Controller {
    static targets = ['lien'];

    connect() {
        const ici = { page: location.pathname, adresse: location.pathname + location.search };
        // Une page du menu n'a pas de bouton : le chemin repart de là
        let chemin = this.hasLienTarget ? this.lire() : [];
        const deja = chemin.findIndex(({ page }) => page === ici.page);

        if (deja !== -1) {
            chemin = chemin.slice(0, deja);
        } else if (/\/nouve[^/]*$/.test(chemin.at(-1)?.page ?? '')) {
            // On ne revient pas au formulaire de ce qui vient d'être créé
            chemin.pop();
        }

        if (this.hasLienTarget && chemin.length) {
            this.lienTarget.href = chemin.at(-1).adresse;
        }

        sessionStorage.setItem(CLE, JSON.stringify([...chemin, ici].slice(-20)));
    }

    lire() {
        try {
            return JSON.parse(sessionStorage.getItem(CLE)) ?? [];
        } catch {
            return [];
        }
    }
}
