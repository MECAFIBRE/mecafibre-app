import { Controller } from '@hotwired/stimulus';

/** Fiche papier : ouvre l'impression une seule fois après le démarrage, quand les photos sont chargées. */
export default class extends Controller {
    static values = { auto: Boolean };

    async connect() {
        if (!this.autoValue) {
            return;
        }

        // Un retour en arrière ou un rechargement ne doit pas relancer l'impression
        this.autoValue = false;
        history.replaceState(history.state, '', location.pathname);
        const photos = Promise.allSettled([...this.element.querySelectorAll('img')].map((image) => image.decode()));
        await Promise.race([Promise.all([photos, document.fonts.ready]), new Promise((suite) => setTimeout(suite, 6000))]);

        if (this.element.isConnected) {
            this.imprimer();
        }
    }

    imprimer() {
        window.print();
    }
}
