import { Controller } from '@hotwired/stimulus';
import { describeFiles, formatSize, mergeFiles } from '../lib/scans.js';

/*
 * Zone de dépôt des scans : glisser-déposer en plus du clic et du clavier, qui passent
 * par le vrai <input type="file">. Les fichiers choisis en plusieurs fois s'ajoutent
 * (un PDF par salle, par paquet…) et chacun peut être retiré avant l'envoi. Ils sont
 * annoncés ; l'envoi reste un bouton (choisir des fichiers ne soumet rien tout seul).
 */
export default class extends Controller {
    static targets = ['zone', 'input', 'chosen', 'list'];
    static values = { max: { type: Number, default: 20 } };

    connect() {
        this.files = [...this.inputTarget.files];
        // Sans DataTransfer (navigateurs anciens), un nouveau choix remplace le précédent, comme un champ ordinaire
        this.canMerge = typeof DataTransfer === 'function';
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
                this.add(event.dataTransfer.files);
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

    /** Choix au clic ou au clavier : les nouveaux fichiers rejoignent les précédents. */
    show() {
        this.add(this.inputTarget.files);
    }

    add(fileList) {
        const { files, refused } = this.canMerge ? mergeFiles(this.files, fileList, this.maxValue) : { files: [...fileList], refused: 0 };
        this.files = files;
        this.sync();
        this.render(refused > 0 ? ` ${this.maxValue} fichiers au plus par envoi : ${refused === 1 ? 'un fichier n’a pas été ajouté' : `${refused} fichiers n’ont pas été ajoutés`}, envoyez-${refused === 1 ? 'le' : 'les'} ensuite.` : '');
    }

    remove(event) {
        const index = Number(event.currentTarget.dataset.index);
        const [removed] = this.files.splice(index, 1);
        this.sync();
        this.render(removed ? ` ${removed.name} retiré.` : '');
        // Le focus reste dans la liste, sur le fichier suivant, ou revient au champ
        const buttons = this.listTarget.querySelectorAll('button');
        (buttons[Math.min(index, buttons.length - 1)] ?? this.inputTarget).focus();
    }

    /** Le champ envoie exactement les fichiers affichés. */
    sync() {
        if (!this.canMerge) {
            return;
        }
        const transfer = new DataTransfer();
        this.files.forEach((file) => transfer.items.add(file));
        this.inputTarget.files = transfer.files;
    }

    render(extra) {
        this.chosenTarget.textContent = (describeFiles(this.files) || (extra ? 'Aucun fichier choisi.' : '')) + extra;
        this.listTarget.replaceChildren(
            ...this.files.map((file, index) => {
                const item = document.createElement('li');
                const name = document.createElement('span');
                name.className = 'name';
                name.textContent = `${file.name} (${formatSize(file.size)})`;
                item.append(name);
                if (this.canMerge) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'btn btn--sm btn--ghost';
                    button.dataset.index = String(index);
                    button.dataset.action = 'dropzone#remove';
                    button.append('Retirer');
                    const hidden = document.createElement('span');
                    hidden.className = 'sr-only';
                    hidden.textContent = ` ${file.name}`;
                    button.append(hidden);
                    item.append(button);
                }
                return item;
            }),
        );
        this.listTarget.hidden = this.files.length === 0;
    }
}
