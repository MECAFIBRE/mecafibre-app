import { Controller } from '@hotwired/stimulus';

export default class extends Controller {
    envoyer() {
        this.element.requestSubmit();
    }
}
