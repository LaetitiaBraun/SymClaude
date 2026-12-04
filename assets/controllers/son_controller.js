import { Controller } from '@hotwired/stimulus';
import { debloquer, estActif, memoriser } from '../audio/piano.js';

/*
 * Bouton « son » de l'en-tête (coupé par défaut).
 *
 * Un clic bascule l'état, le mémorise dans localStorage (clé `son` = `on` / `off`), met à jour
 * `aria-pressed`, `aria-label` et `title`, et émet `son:change` sur window. Le clic est le geste
 * qui crée / débloque l'AudioContext (politique d'autoplay des navigateurs).
 */
export default class extends Controller {
    connect() {
        this.majLibelle();
    }

    toggle() {
        const actif = !estActif();
        memoriser(actif);
        if (actif) {
            debloquer();
        }
        this.majLibelle();
        window.dispatchEvent(new CustomEvent('son:change', { detail: { actif } }));
    }

    majLibelle() {
        const actif = estActif();
        const libelle = actif ? 'Couper le son des pianos' : 'Activer le son des pianos';
        this.element.setAttribute('aria-pressed', actif ? 'true' : 'false');
        this.element.setAttribute('aria-label', libelle);
        this.element.title = libelle;
    }
}
