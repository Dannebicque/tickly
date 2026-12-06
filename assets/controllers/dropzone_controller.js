import { Controller } from '@hotwired/stimulus';

/*
 * Zone de dépôt des scans (maquette) : glisser-déposer en plus du clic et du clavier,
 * qui passent par le vrai <input type="file">. Le traitement est simulé.
 */
export default class extends Controller {
    static targets = ['zone', 'input', 'list', 'empty'];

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
            this.addFiles(event.dataTransfer.files);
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

    add() {
        this.addFiles(this.inputTarget.files);
    }

    addFiles(files) {
        if (this.hasEmptyTarget) {
            this.emptyTarget.remove();
        }
        [...files].forEach((file) => {
            const item = document.createElement('li');
            const pages = 24;
            let read = 0;
            item.innerHTML = '<span><span class="name"></span><br><span class="note"></span></span><span class="badge badge--accent">En cours</span>';
            item.querySelector('.name').textContent = file.name;
            const note = item.querySelector('.note');
            const badge = item.querySelector('.badge');
            note.textContent = `Lecture en cours : 0 page sur ${pages}`;
            this.listTarget.append(item);

            const timer = setInterval(() => {
                read = Math.min(pages, read + 6);
                note.textContent = read < pages ? `Lecture en cours : ${read} pages sur ${pages}` : `${pages} pages, toutes reconnues`;
                if (read >= pages) {
                    clearInterval(timer);
                    badge.className = 'badge badge--ok';
                    badge.textContent = 'Traité';
                }
            }, 500);
        });
    }
}
