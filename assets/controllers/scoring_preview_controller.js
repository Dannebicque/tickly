import { Controller } from '@hotwired/stimulus';

/*
 * Écran Mise en page : recharge l'aperçu du barème (cadre Turbo « scoring-preview ») avec les réglages
 * en cours de saisie, sans les enregistrer. Chaque champ concerné porte data-param, le nom du paramètre.
 */
export default class extends Controller {
    static targets = ['field', 'status'];
    static values = { url: String };

    schedule(event) {
        if (!this.fieldTargets.includes(event.target)) return;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.refresh(), 400);
    }

    refresh() {
        const frame = document.getElementById('scoring-preview');
        if (!frame) return;
        const params = new URLSearchParams();
        this.fieldTargets.forEach((field) => params.set(field.dataset.param, field.value));
        frame.addEventListener('turbo:frame-load', () => {
            if (this.hasStatusTarget) this.statusTarget.textContent = 'Aperçu du barème mis à jour.';
        }, { once: true });
        frame.src = `${this.urlValue}?${params}`;
    }

    disconnect() {
        clearTimeout(this.timer);
    }
}
