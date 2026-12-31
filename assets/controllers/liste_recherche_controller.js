import { Controller } from '@hotwired/stimulus';

/* stimulusFetch: 'lazy' */
const simplifier = (texte) => texte.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();

/** Remplace une longue liste déroulante par un champ de recherche. Sans JavaScript, la liste d'origine reste. */
export default class extends Controller {
    static values = { invite: String };

    connect() {
        const id = `${this.element.id}-recherche`;
        this.champ = Object.assign(document.createElement('input'), { type: 'text', id, autocomplete: 'off', placeholder: this.inviteValue });
        this.liste = Object.assign(document.createElement('div'), { id: `${id}-liste`, hidden: true });
        this.cadre = Object.assign(document.createElement('div'), { className: 'liste-recherche' });
        this.champ.setAttribute('role', 'combobox');
        this.champ.setAttribute('aria-autocomplete', 'list');
        this.champ.setAttribute('aria-controls', this.liste.id);
        this.liste.setAttribute('role', 'listbox');
        this.cadre.append(this.champ, this.liste);
        this.element.after(this.cadre);
        this.element.hidden = true;
        this.etiquette = document.querySelector(`label[for="${this.element.id}"]`);
        this.etiquette?.setAttribute('for', id);

        this.champ.addEventListener('focus', () => this.champ.select());
        this.champ.addEventListener('click', () => this.liste.hidden && this.ouvrir());
        this.champ.addEventListener('input', () => this.ouvrir(this.champ.value));
        this.champ.addEventListener('keydown', (evenement) => this.touche(evenement));
        this.champ.addEventListener('blur', () => this.quitter());
        // Le champ garde le focus pendant un clic ou un défilement dans la liste
        this.liste.addEventListener('mousedown', (evenement) => evenement.preventDefault());
        this.liste.addEventListener('click', ({ target }) => {
            const ligne = target.closest('[role=option]');

            if (ligne) {
                this.choisir(ligne.dataset.valeur);
            }
        });
        this.fermer();
    }

    disconnect() {
        this.cadre.remove();
        this.element.hidden = false;
        this.etiquette?.setAttribute('for', this.element.id);
    }

    ouvrir(recherche = '') {
        const mots = simplifier(recherche).split(/\s+/).filter(Boolean);
        const lignes = [];
        let groupe = null;

        for (const option of this.element.options) {
            const texte = simplifier(option.text);
            // Un numéro se cherche avec ou sans espaces
            const colle = texte.replace(/[\s.]/g, '');

            if (mots.length && (option.value === '' || !(mots.every((mot) => texte.includes(mot)) || colle.includes(mots.join(''))))) {
                continue;
            }

            const parent = option.parentElement.label ?? null;

            if (parent && parent !== groupe) {
                lignes.push(Object.assign(document.createElement('p'), { textContent: parent }));
            }

            groupe = parent;
            lignes.push(this.ligne(option));
        }

        if (!lignes.length) {
            lignes.push(Object.assign(document.createElement('p'), { textContent: 'Aucun résultat' }));
        }

        this.liste.replaceChildren(...lignes);
        this.liste.hidden = false;
        this.champ.setAttribute('aria-expanded', 'true');
        this.activer(mots.length ? this.lignes[0] : this.lignes.find((l) => l.dataset.valeur === this.element.value));
    }

    ligne(option) {
        const [nom, ...details] = option.text.trim().split(', ');
        const ligne = Object.assign(document.createElement('div'), { id: `${this.liste.id}-${option.index}` });
        ligne.setAttribute('role', 'option');
        ligne.setAttribute('aria-selected', option.selected);
        ligne.dataset.valeur = option.value;
        ligne.append(Object.assign(document.createElement('span'), { textContent: nom }));

        if (details.length) {
            ligne.append(Object.assign(document.createElement('small'), { textContent: details.join(', ') }));
        }

        return ligne;
    }

    get lignes() {
        return [...this.liste.querySelectorAll('[role=option]')];
    }

    activer(ligne) {
        this.active?.classList.remove('active');
        this.active = ligne;

        if (!ligne) {
            this.champ.removeAttribute('aria-activedescendant');
            return;
        }

        ligne.classList.add('active');
        ligne.scrollIntoView({ block: 'nearest' });
        this.champ.setAttribute('aria-activedescendant', ligne.id);
    }

    touche(evenement) {
        const pas = { ArrowDown: 1, ArrowUp: -1 }[evenement.key];

        if (pas) {
            evenement.preventDefault();

            if (this.liste.hidden) {
                this.ouvrir();
                return;
            }

            const lignes = this.lignes;
            this.activer(lignes[Math.min(lignes.length - 1, Math.max(0, lignes.indexOf(this.active) + pas))]);
        } else if (evenement.key === 'Enter') {
            evenement.preventDefault();

            if (!this.liste.hidden && this.active) {
                this.choisir(this.active.dataset.valeur);
            }
        } else if (evenement.key === 'Escape' && !this.liste.hidden) {
            evenement.preventDefault();
            this.fermer();
        }
    }

    quitter() {
        if (this.champ.value.trim() === '' && this.element.value !== '') {
            this.choisir('');
        } else {
            this.fermer();
        }
    }

    choisir(valeur) {
        const change = valeur !== this.element.value;
        this.element.value = valeur;
        this.fermer();

        if (change) {
            this.element.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    fermer() {
        this.liste.hidden = true;
        this.activer(null);
        this.champ.setAttribute('aria-expanded', 'false');
        this.champ.value = this.element.value === '' ? '' : this.element.selectedOptions[0].text.trim();
    }
}
