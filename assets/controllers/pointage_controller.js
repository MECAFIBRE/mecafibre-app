import { Controller } from '@hotwired/stimulus';

const PREFIXE = 'pointage-en-attente:';
const CACHE = 'pointage-hors-connexion';
const DELAI_ENVOI = 10000;
const DELAI_RENVOI = 20000;

/**
 * Envoi d'un pointage qui résiste aux coupures de réseau. Il est gardé sur la tablette avant de
 * partir, et n'en est retiré que lorsque le serveur confirme l'avoir reçu. Chaque pointage porte
 * une clé fabriquée ici, pour que deux envois du même appui ne comptent qu'une fois.
 *
 * Sur la page des prénoms, il propose aussi un pointage de secours si le réseau est déjà coupé.
 * hors_connexion.js.twig ramène alors ici avec « #secours- » suivi du numéro du salarié.
 */
export default class extends Controller {
    static targets = ['etat', 'equipe', 'salarie', 'secours', 'prenom'];
    static values = { url: String, accueil: String, script: String, preuve: String, ecoulees: Number, max: Number };

    connect() {
        this.ouvertA = Date.now();
        this.renvoyer = () => this.viderLaFile();
        addEventListener('online', this.renvoyer);
        this.minuteur = setInterval(this.renvoyer, DELAI_RENVOI);
        this.viderLaFile();

        if (this.hasScriptValue) {
            this.preparerHorsConnexion();
            this.ouvrirSecours();
        }
    }

    disconnect() {
        removeEventListener('online', this.renvoyer);
        clearInterval(this.minuteur);
        clearTimeout(this.copie);
        clearTimeout(this.oubli);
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

    async preparerHorsConnexion() {
        if (!('serviceWorker' in navigator)) {
            return;
        }

        try {
            await navigator.serviceWorker.register(this.scriptValue, { scope: this.accueilValue });
        } catch {
            return;
        }

        // Laisse le temps aux scripts et aux polices d'arriver avant d'en faire la copie
        this.copie = setTimeout(() => this.copierLaPage().catch(() => {}), 3000);
    }

    async copierLaPage() {
        const page = await fetch(this.accueilValue, { cache: 'no-store' });

        if (!page.ok || page.redirected) {
            return;
        }

        const cache = await caches.open(CACHE);
        const fichiers = performance.getEntriesByType('resource').map(({ name }) => name)
            .filter((adresse) => new URL(adresse).origin === location.origin && new URL(adresse).pathname.startsWith('/assets/'));
        const adresses = [...new Set(fichiers)];
        await Promise.all(adresses.map(async (adresse) => (await cache.match(adresse, { ignoreVary: true })) || cache.add(adresse)));
        await cache.put(this.accueilValue, page);

        const utiles = [...adresses, new URL(this.accueilValue, location.href).href];
        await Promise.all((await cache.keys()).filter(({ url }) => !utiles.includes(url)).map((ancien) => cache.delete(ancien)));
    }

    async ouvrirSecours() {
        const id = location.hash.match(/^#secours-(\d+)$/)?.[1];
        const salarie = this.salarieTargets.find((lien) => lien.dataset.id === id);

        if (!salarie) {
            return;
        }

        history.replaceState(null, '', location.pathname);

        // Le réseau est peut-être revenu entre-temps : le code personnel reste la règle
        try {
            if ((await fetch(salarie.href, { cache: 'no-store', signal: AbortSignal.timeout(3000) })).ok) {
                location.href = salarie.href;

                return;
            }
        } catch {
            // Toujours coupé
        }

        this.choisi = salarie.dataset;
        this.prenomTarget.textContent = this.choisi.prenom;
        this.basculerSecours(true);
        // Un prénom choisi puis abandonné ne doit pas servir au suivant
        this.oubli = setTimeout(() => this.fermerSecours(), 60000);
    }

    fermerSecours() {
        clearTimeout(this.oubli);
        this.choisi = null;
        this.basculerSecours(false);
    }

    basculerSecours(ouvert) {
        this.secoursTarget.hidden = !ouvert;
        this.equipeTarget.hidden = ouvert;
    }

    pointerSansReseau({ params: { type }, currentTarget }) {
        if (!this.choisi) {
            return;
        }

        const { prenom, secours } = this.choisi;
        const maintenant = new Date();
        const cle = crypto.randomUUID();
        const garde = this.garder(cle, { url: secours, champs: { type, cle, appuye_a: maintenant.getTime() } });
        const heure = maintenant.toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
        this.fermerSecours();
        this.dire(garde
            ? `${prenom} : ${currentTarget.textContent.toLowerCase()} à ${heure}, gardé sur la tablette. Un responsable le validera.`
            : 'Pointage non enregistré : prévenez un responsable.');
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
                body: new URLSearchParams({ ...attente.champs, envoye_a: Date.now() }),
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
