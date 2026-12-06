import { Controller } from '@hotwired/stimulus';

/*
 * Bascule clair / sombre. Par défaut le thème suit le système ;
 * un choix explicite est mémorisé (localStorage) et appliqué avant l'affichage
 * par le script en ligne de base.html.twig.
 */
export default class extends Controller {
    static targets = ['button'];

    connect() {
        this.media = window.matchMedia('(prefers-color-scheme: dark)');
        this.sync = () => this.render();
        this.media.addEventListener('change', this.sync);
        this.render();
    }

    disconnect() {
        this.media.removeEventListener('change', this.sync);
    }

    toggle() {
        const next = this.isDark() ? 'light' : 'dark';
        this.element.dataset.theme = next;
        try {
            localStorage.setItem('tickly-theme', next);
        } catch {
            // stockage indisponible (navigation privée) : le choix vaut pour la page
        }
        this.render();
    }

    isDark() {
        const forced = this.element.dataset.theme;
        return forced ? forced === 'dark' : this.media.matches;
    }

    render() {
        if (this.hasButtonTarget) {
            this.buttonTarget.setAttribute('aria-pressed', String(this.isDark()));
        }
    }
}
