import { Controller } from '@hotwired/stimulus';

/** En-tête du site (transparent sur le bandeau photo, blanc ensuite) et volet de l'admin. Menu déroulant sur mobile. */
export default class extends Controller {
    static targets = ['bouton'];

    connect() {
        this.defiler = () => this.element.classList.toggle('defile', window.scrollY > 260);
        window.addEventListener('scroll', this.defiler, { passive: true });
        this.defiler();
    }

    disconnect() {
        window.removeEventListener('scroll', this.defiler);
    }

    basculer() {
        const ouvert = this.element.classList.toggle('ouvert');
        this.boutonTarget.textContent = ouvert ? 'Fermer' : 'Menu';
        this.boutonTarget.setAttribute('aria-expanded', ouvert);
    }
}
