import { Controller } from '@hotwired/stimulus';
import { rememberFocus } from '../lib/frameFocus.js';
import { FIRST_DELAY, nextDelay } from '../lib/scans.js';

/*
 * Étapes Scans et Impression : tant qu'un fichier attend sa lecture ou qu'un PDF se prépare,
 * recharge la zone (Turbo Frame) à intervalle croissant. Le texte du bilan n'est annoncé (role="status")
 * que lorsqu'il change, jamais à chaque actualisation. Le focus reste sur le même élément, et une saisie
 * commencée dans la zone suspend l'actualisation pour ne pas être effacée.
 */
export default class extends Controller {
    static targets = ['frame', 'status', 'announce'];
    static values = { url: String };

    connect() {
        this.delay = FIRST_DELAY;
        this.last = this.announcement();
        this.loaded = () => this.afterLoad();
        this.frameTarget.addEventListener('turbo:frame-load', this.loaded);
        this.edited = () => (this.editing = true);
        this.frameTarget.addEventListener('input', this.edited);
        this.beforeRender = () => (this.restoreFocus = rememberFocus(this.frameTarget));
        this.frameTarget.addEventListener('turbo:before-frame-render', this.beforeRender);
        this.schedule();
    }

    disconnect() {
        clearTimeout(this.timer);
        this.frameTarget.removeEventListener('turbo:frame-load', this.loaded);
        this.frameTarget.removeEventListener('input', this.edited);
        this.frameTarget.removeEventListener('turbo:before-frame-render', this.beforeRender);
    }

    pending() {
        return this.hasAnnounceTarget && Number(this.announceTarget.dataset.pending) > 0;
    }

    announcement() {
        return this.hasAnnounceTarget ? this.announceTarget.textContent.trim() : '';
    }

    schedule() {
        clearTimeout(this.timer);
        if (!this.pending()) {
            return;
        }
        this.timer = setTimeout(() => {
            if (this.editing) {
                this.schedule();
                return;
            }
            if (this.frameTarget.getAttribute('src') === this.urlValue) {
                this.frameTarget.reload();
            } else {
                this.frameTarget.src = this.urlValue;
            }
        }, this.delay);
    }

    afterLoad() {
        this.restoreFocus?.(this.frameTarget.closest('main')?.querySelector('h1'));
        this.restoreFocus = null;
        const text = this.announcement();
        const changed = text !== this.last;
        if (changed) {
            this.statusTarget.textContent = text;
            this.last = text;
        }
        this.delay = nextDelay(this.delay, changed);
        this.schedule();
    }
}
