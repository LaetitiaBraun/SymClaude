import { Controller } from '@hotwired/stimulus';

/*
 * Bouton clair / sombre de l'en-tête.
 *
 * Sans choix mémorisé, le mode du système s'applique (CSS `color-scheme: light dark`).
 * Un clic bascule vers le mode opposé au mode affiché, le pose en `data-theme` sur <html>
 * et le mémorise dans localStorage (clé `theme`). Le petit script en ligne de base.html.twig
 * le réapplique avant l'affichage des pages suivantes.
 */
export default class extends Controller {
    connect() {
        this.media = window.matchMedia('(prefers-color-scheme: dark)');
        this.rafraichir = () => this.majLibelle();
        this.media.addEventListener('change', this.rafraichir);
        this.majLibelle();
    }

    disconnect() {
        this.media.removeEventListener('change', this.rafraichir);
    }

    toggle() {
        const suivant = this.modeActuel() === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = suivant;
        try {
            localStorage.setItem('theme', suivant);
        } catch (e) {
            // Stockage indisponible (navigation privée stricte) : le choix vaut pour la page.
        }
        this.majLibelle();
    }

    modeActuel() {
        return document.documentElement.dataset.theme ?? (this.media.matches ? 'dark' : 'light');
    }

    majLibelle() {
        const libelle = this.modeActuel() === 'dark' ? 'Passer en mode clair' : 'Passer en mode sombre';
        this.element.setAttribute('aria-label', libelle);
        this.element.title = libelle;
    }
}
