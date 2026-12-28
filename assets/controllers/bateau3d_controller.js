import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Bateau 3D de l'accueil. Une image fixe tient la place, et reste seule si la 3D ne peut pas se charger. */
export default class extends Controller {
    static targets = ['cadre', 'toile'];

    connect() {
        this.vue = 'moteur';
        this.approche = new IntersectionObserver(([entree]) => entree.isIntersecting && this.charger(), { rootMargin: '600px' });
        this.approche.observe(this.cadreTarget);
    }

    disconnect() {
        this.approche.disconnect();
        this.bateau?.arreter();
        this.bateau = null;
        this.cadreTarget.classList.remove('pret');
    }

    async charger() {
        this.approche.disconnect();

        try {
            const { creerBateau } = await import('../bateau.js');

            if (!this.element.isConnected) {
                return;
            }

            // Un canvas dont le contexte a été libéré ne se réutilise pas
            const toile = this.toileTarget.cloneNode();
            this.toileTarget.replaceWith(toile);
            this.bateau = creerBateau(toile, matchMedia('(prefers-reduced-motion: reduce)').matches);
            this.bateau.montrer(this.vue);
            this.cadreTarget.classList.add('pret');
        } catch (erreur) {
            console.warn('Bateau 3D indisponible', erreur);
        }
    }

    montrer({ currentTarget, params }) {
        if (currentTarget.open) {
            this.vue = params.vue;
            this.bateau?.montrer(this.vue);
        }
    }
}
