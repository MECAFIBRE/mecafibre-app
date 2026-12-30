import { Controller } from '@hotwired/stimulus';

const PREFIXE = 'pointage-en-attente:';
const DELAI_ENVOI = 10000;
const DELAI_RENVOI = 20000;

/**
 * Envoi d'un pointage qui résiste aux coupures de réseau. Il est gardé sur la tablette avant de
 * partir, et n'en est retiré que lorsque le serveur confirme l'avoir reçu. Chaque pointage porte
 * une clé fabriquée ici, pour que deux envois du même appui ne comptent qu'une fois.
 */
export default class extends Controller {
    static targets = ['etat'];
    static values = { url: String, accueil: String, preuve: String, ecoulees: Number, max: Number };

    connect() {
        this.ouvertA = Date.now();
        this.renvoyer = () => this.viderLaFile();
        addEventListener('online', this.renvoyer);
        this.minuteur = setInterval(this.renvoyer, DELAI_RENVOI);
        this.viderLaFile();
    }

    disconnect() {
        removeEventListener('online', this.renvoyer);
        clearInterval(this.minuteur);
    }

    async envoyer(event) {
        event.preventDefault();

        if (this.appuye) {
            return;
        }

        const secondes = this.ecouleesValue + Math.max(0, Math.floor((Date.now() - this.ouvertA) / 1000));

        if (secondes > this.maxValue) {
            this.dire('Trop de temps a passé : reprenez depuis votre prénom.');

            return;
        }

        this.appuye = true;
        this.element.querySelectorAll('button').forEach((bouton) => { bouton.disabled = true; });

        const cle = crypto.randomUUID();
        const attente = {
            url: this.urlValue,
            champs: { type: new FormData(event.target).get('type'), cle, preuve: this.preuveValue, secondes },
        };
        const garde = this.garder(cle, attente);

        if (await this.transmettre(attente)) {
            localStorage.removeItem(PREFIXE + cle);
            window.location.href = this.accueilValue;

            return;
        }

        this.dire(garde
            ? 'Pas de réseau. Pointage gardé sur la tablette, il partira tout seul.'
            : "Pointage non enregistré : prévenez un responsable.");
    }

    async viderLaFile() {
        if (this.enCours) {
            return;
        }

        this.enCours = true;
        let restants = 0;
        let partis = 0;

        for (const nom of Object.keys(localStorage).filter((nom) => nom.startsWith(PREFIXE))) {
            if (await this.transmettre(JSON.parse(localStorage.getItem(nom)))) {
                localStorage.removeItem(nom);
                partis++;
            } else {
                restants++;
            }
        }

        this.enCours = false;

        if (restants > 0) {
            this.dire(`${restants} pointage(s) en attente d'envoi. Si ce message reste affiché avec du réseau, prévenez un responsable.`);
        } else if (partis > 0) {
            if (this.appuye) {
                window.location.href = this.accueilValue;
            } else {
                this.dire('Les pointages en attente ont été envoyés.');
            }
        }
    }

    /** Vrai seulement si le serveur confirme : une page d'erreur ou de connexion ne compte pas. */
    async transmettre(attente) {
        try {
            const reponse = await fetch(attente.url, {
                method: 'POST',
                body: new URLSearchParams(attente.champs),
                signal: AbortSignal.timeout(DELAI_ENVOI),
            });

            return reponse.ok && (await reponse.json()).recu === true;
        } catch {
            return false;
        }
    }

    garder(cle, attente) {
        try {
            localStorage.setItem(PREFIXE + cle, JSON.stringify(attente));

            return true;
        } catch {
            return false;
        }
    }

    dire(message) {
        (this.hasEtatTarget ? this.etatTarget : this.element).textContent = message;
    }
}
