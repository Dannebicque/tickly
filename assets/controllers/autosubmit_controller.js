import { Controller } from '@hotwired/stimulus';

/* Envoie le formulaire dès qu'un filtre change (le bouton <noscript> prend le relais sans JS). */
export default class extends Controller {
    submit() {
        this.element.requestSubmit();
    }
}
