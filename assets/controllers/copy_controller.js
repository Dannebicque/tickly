import { Controller } from '@hotwired/stimulus';

/*
 * Copie le contenu d'un champ. Le bouton reste caché quand le navigateur ne le permet pas
 * (page servie sans HTTPS) : le champ se sélectionne alors à la main.
 */
export default class extends Controller {
    static targets = ['source', 'button', 'status'];

    connect() {
        this.buttonTarget.hidden = !navigator.clipboard;
    }

    async copy() {
        try {
            await navigator.clipboard.writeText(this.sourceTarget.value);
            this.statusTarget.textContent = 'Adresse copiée.';
        } catch {
            this.sourceTarget.select();
            this.statusTarget.textContent = 'La copie a échoué : l\'adresse est sélectionnée, copiez-la au clavier.';
        }
    }
}
