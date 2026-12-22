import { Controller } from '@hotwired/stimulus';

/*
 * Écran « Ajuster le barème » : relance l'essai (bouton « Essayer », cadre Turbo) quand un réglage change,
 * sans rien enregistrer, et annonce le résultat aux lecteurs d'écran.
 */
export default class extends Controller {
    static targets = ['form', 'try', 'frame', 'status'];

    connect() {
        this.announce = this.announce.bind(this);
        this.element.addEventListener('turbo:frame-load', this.announce);
    }

    disconnect() {
        clearTimeout(this.timer);
        this.element.removeEventListener('turbo:frame-load', this.announce);
    }

    schedule() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.formTarget.requestSubmit(this.tryTarget), 600);
    }

    /** Un envoi part déjà (« Essayer » ou « Enregistrer ») : pas de second essai derrière. */
    cancel() {
        clearTimeout(this.timer);
    }

    announce() {
        this.statusTarget.textContent = this.frameTarget.querySelector('[data-summary]')?.dataset.summary ?? '';
    }
}
