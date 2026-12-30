import { Controller } from '@hotwired/stimulus';

const EN_ATTENTE = 'pointages-en-attente';

/**
 * Envoi d'un pointage qui résiste aux coupures de réseau. Le pointage part tout de suite ;
 * s'il n'arrive pas, il est gardé sur la tablette et renvoyé plus tard. Chaque pointage porte
 * une clé fabriquée ici, pour que deux envois du même appui ne comptent qu'une fois.
 */
export default class extends Controller {
    static targets = ['cle', 'etat'];
    static values = { url: String };

    connect() {
        this.viderLaFile();
        this.renvoyer = () => this.viderLaFile();
        addEventListener('online', this.renvoyer);
    }

    disconnect() {
        removeEventListener('online', this.renvoyer);
    }

    async envoyer(event) {
        const form = event.currentTarget;
        const cle = form.querySelector('[data-pointage-target="cle"]');

        if (cle && !cle.value) {
            cle.value = crypto.randomUUID();
        }

        // Hors connexion, on garde le pointage et on laisse la page suivre son cours
        if (!navigator.onLine) {
            event.preventDefault();
            this.mettreDeCote(new FormData(form));
            this.dire("Pointage gardé sur la tablette : il partira au retour du réseau.");
        }
    }

    mettreDeCote(donnees) {
        const file = this.file();
        file.push({ url: this.urlValue, champs: Object.fromEntries(donnees) });
        this.enregistrer(file);
    }

    async viderLaFile() {
        const file = this.file();

        if (file.length === 0) {
            return;
        }

        const restants = [];

        for (const attente of file) {
            try {
                const reponse = await fetch(attente.url, {
                    method: 'POST',
                    body: new URLSearchParams(attente.champs),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                });

                if (!reponse.ok) {
                    restants.push(attente);
                }
            } catch {
                restants.push(attente);
            }
        }

        this.enregistrer(restants);

        if (restants.length === 0) {
            this.dire('Les pointages en attente ont été envoyés.');
        }
    }

    file() {
        try {
            return JSON.parse(localStorage.getItem(EN_ATTENTE) ?? '[]');
        } catch {
            return [];
        }
    }

    enregistrer(file) {
        try {
            localStorage.setItem(EN_ATTENTE, JSON.stringify(file));
        } catch {
            // Stockage plein ou bloqué : rien à faire de plus, le pointage reste à refaire
        }
    }

    dire(message) {
        if (this.hasEtatTarget) {
            this.etatTarget.textContent = message;
        }
    }
}
