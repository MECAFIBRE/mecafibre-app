import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Galerie d'une fiche : les miniatures changent la photo, un clic l'affiche en grand, entière. */
export default class extends Controller {
    static targets = ['bande', 'photo', 'fenetre', 'planche', 'compteur'];

    disconnect() {
        // Turbo garde la page en mémoire : elle ne doit pas revenir avec la fenêtre ouverte
        this.fenetreTarget.close();
        this.plancheTarget.replaceChildren();
    }

    choisir(evenement) {
        evenement.preventDefault();
        this.aller(this.bandeTarget, evenement.params.rang);
    }

    ouvrir(evenement) {
        // Ouvrir dans un nouvel onglet reste possible
        if (evenement.metaKey || evenement.ctrlKey || evenement.shiftKey) {
            return;
        }

        evenement.preventDefault();

        if (!this.plancheTarget.childElementCount) {
            this.plancheTarget.append(...this.photoTargets.map((lien) => {
                const cadre = document.createElement('div');
                const image = new Image();
                image.src = lien.href;
                image.alt = lien.querySelector('img').alt;
                cadre.append(image);

                return cadre;
            }));
        }

        this.fenetreTarget.showModal();
        this.aller(this.plancheTarget, evenement.params.rang, 'instant');
        this.compter();
    }

    fermer() {
        this.aller(this.bandeTarget, this.rang, 'instant');
        this.fenetreTarget.close();
    }

    /** Un clic à côté de la photo ferme aussi. */
    fermerAuFond({ target }) {
        if (target.parentElement === this.plancheTarget) {
            this.fermer();
        }
    }

    precedente() {
        this.tourner(-1);
    }

    suivante() {
        this.tourner(1);
    }

    clavier(evenement) {
        const sens = { ArrowLeft: -1, ArrowRight: 1 }[evenement.key];

        if (sens) {
            evenement.preventDefault();
            this.tourner(sens);
        }
    }

    compter() {
        this.compteurTarget.textContent = `${this.rang + 1} sur ${this.photoTargets.length}`;
    }

    /** Après la dernière photo, on revient à la première. */
    tourner(sens) {
        const nombre = this.photoTargets.length;
        this.aller(this.plancheTarget, (this.rang + sens + nombre) % nombre, 'instant');
        this.compter();
    }

    aller(bande, rang, behavior = 'smooth') {
        bande.scrollTo({ left: rang * bande.clientWidth, behavior });
    }

    get rang() {
        return Math.round(this.plancheTarget.scrollLeft / this.plancheTarget.clientWidth);
    }
}
