import { Controller } from '@hotwired/stimulus';
import { jouerArpege } from '../audio/piano.js';

/*
 * Joue l'arpège d'un piano au survol ou au focus clavier d'une carte du catalogue (pas sur la
 * page détail, où l'on joue au clavier : choix de l'utilisatrice). La cote (cm) et la forme (queue ou droit) viennent du serveur (`data-piano-son-longueur-value`) ;
 * la synthèse est dans assets/audio/piano.js. Rien ne joue si le bouton « son » est coupé.
 */
export default class extends Controller {
    static values = { longueur: { type: Number, default: 212 },
        forme: { type: String, default: 'queue' },
    };

    jouer(evenement) {
        // Le clavier de la page est activé : on joue à la main, pas de survol sonore par-dessus.
        if (document.documentElement.hasAttribute('data-clavier-actif')) {
            return;
        }
        // Un clic sur le lien donne le focus alors que le pointeur est déjà dessus : ne pas rejouer.
        if (evenement.type === 'focusin' && this.element.matches(':hover')) {
            return;
        }
        jouerArpege(this.longueurValue, this.formeValue);
    }
}
