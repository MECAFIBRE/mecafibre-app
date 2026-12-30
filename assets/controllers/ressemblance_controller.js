import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
/** Signale les fiches ressemblantes pendant la saisie. Le serveur revérifie à l'enregistrement. */
export default class extends Controller {
    static targets = ['nom', 'immatriculation', 'telephone', 'email', 'bloc', 'resultat'];
    static values = { url: String };

    disconnect() {
        this.requete?.abort();
    }

    async charger({ target }) {
        const champs = ['nom', 'immatriculation', 'telephone', 'email'].filter((champ) => this[`has${champ[0].toUpperCase()}${champ.slice(1)}Target`]);

        if (!champs.some((champ) => this[`${champ}Target`] === target)) {
            return;
        }

        this.requete?.abort();
        this.requete = new AbortController();
        const adresse = new URL(this.urlValue, location.href);
        champs.forEach((champ) => adresse.searchParams.set(champ, this[`${champ}Target`].value));

        try {
            const reponse = await fetch(adresse, { signal: this.requete.signal });

            if (reponse.ok && !reponse.redirected) {
                this.resultatTarget.innerHTML = await reponse.text();
                this.blocTarget.hidden = this.resultatTarget.textContent.trim() === '';
            }
        } catch (erreur) {
            if (erreur.name !== 'AbortError') {
                throw erreur;
            }
        }
    }
}
