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
        const checked = (suffix) => this.element.querySelector(`input[name$="[${suffix}]"]:checked`);
        document.dispatchEvent(new CustomEvent('tickly:layout-change', {
            detail: {
                big: checked('template')?.value === 'big',
                separate: checked('answerSheet')?.value === 'separate',
                showPoints: Boolean(checked('showPoints')),
            },
        }));
    }
}
