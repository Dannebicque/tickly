import { Controller } from '@hotwired/stimulus';

/*
 * Écran Mise en page : transmet les réglages du formulaire Twig à l'aperçu Vue
 * (PaperPreview, option listen) par un évènement du document.
 */
export default class extends Controller {
    connect() {
        this.update();
    }

    update() {
        const data = new FormData(this.element);
        document.dispatchEvent(new CustomEvent('tickly:layout-change', {
            detail: {
                big: data.get('template') === 'big',
                showPoints: data.has('show_points'),
            },
        }));
    }
}
