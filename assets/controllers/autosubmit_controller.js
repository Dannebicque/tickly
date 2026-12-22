import { Controller } from '@hotwired/stimulus';

/* Envoie le formulaire dès qu'un filtre change (le bouton <noscript> prend le relais sans JS).
   Le résultat (data-announce du choix) est annoncé quand la liste est à jour. */
export default class extends Controller {
    static targets = ['status'];

    submit(event) {
        const { announce } = event.target.dataset;
        const frame = document.getElementById(this.element.dataset.turboFrame);
        if (announce && frame && this.hasStatusTarget) {
            frame.addEventListener('turbo:frame-load', () => (this.statusTarget.textContent = announce), { once: true });
        }
        this.element.requestSubmit();
    }
}
