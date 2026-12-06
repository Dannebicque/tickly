import { Controller } from '@hotwired/stimulus';
import { describeFiles } from '../lib/scans.js';

/*
 * Zone de dépôt des scans : glisser-déposer en plus du clic et du clavier, qui passent
 * par le vrai <input type="file">. Les fichiers choisis sont annoncés ; l'envoi reste
 * un bouton (choisir des fichiers ne soumet rien tout seul).
 */
export default class extends Controller {
    static targets = ['zone', 'input', 'chosen'];

    connect() {
        this.over = (event) => {
            event.preventDefault();
            this.zoneTarget.classList.add('is-over');
        };
        this.leave = (event) => {
            event.preventDefault();
            this.zoneTarget.classList.remove('is-over');
        };
        this.drop = (event) => {
            this.leave(event);
            if (event.dataTransfer?.files.length) {
                this.inputTarget.files = event.dataTransfer.files;
                this.show();
            }
        };
        ['dragenter', 'dragover'].forEach((type) => this.zoneTarget.addEventListener(type, this.over));
        this.zoneTarget.addEventListener('dragleave', this.leave);
        this.zoneTarget.addEventListener('drop', this.drop);
    }

    disconnect() {
        ['dragenter', 'dragover'].forEach((type) => this.zoneTarget.removeEventListener(type, this.over));
        this.zoneTarget.removeEventListener('dragleave', this.leave);
        this.zoneTarget.removeEventListener('drop', this.drop);
    }

    show() {
        this.chosenTarget.textContent = describeFiles(this.inputTarget.files);
    }
}
