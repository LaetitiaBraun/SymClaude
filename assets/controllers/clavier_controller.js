import { Controller } from '@hotwired/stimulus';
import { couper, jouerNote } from '../audio/piano.js';

/*
 * Clavier jouable d'un piano (page détail) : clavier d'ordinateur, souris ou toucher.
 *
 * Le clavier dessiné couvre 4 octaves (Do 2 à Do 6, numéros MIDI 36 à 84, `data-note`). Toutes
 * les touches sont reliées au clavier d'ordinateur, par position physique (`KeyboardEvent.code`,
 * donc valable pour toute disposition) : les 29 touches blanches suivent, dans l'ordre, la rangée
 * des chiffres (1 à 0), puis Q à P, puis A à L (positions QWERTY ; en AZERTY : 1 à 0, A à P, Q à L).
 * Les chiffres du pavé numérique jouent comme ceux de la rangée du haut (habitude AZERTY).
 * Maj + touche blanche joue la touche noire juste au-dessus ; pour Mi, Si et Do 6 (pas de noire
 * au-dessus dans l'étendue), Maj + touche joue la blanche elle-même. Le code HTML porte la
 * correspondance (`data-code` sur les blanches, `data-code-maj` sur les noires). La note jouée est
 * mémorisée au `keydown` par `code` physique et relâchée au `keyup` du même `code`, quel que soit
 * l'état de Maj à ce moment-là. Un `keydown` non répété sur un `code` déjà tenu signifie que son
 * `keyup` a été perdu (focus, menu système, touches rémanentes…) : l'ancienne note est relâchée et
 * la touche rejouée, au lieu de rester muette. La barre d'espace est la pédale de sustain ; Échap
 * désactive.
 *
 * Les lettres affichées suivent la disposition réelle quand le navigateur la fournit
 * (`navigator.keyboard.getLayoutMap`), sinon l'AZERTY ; la rangée des chiffres affiche toujours
 * le chiffre.
 *
 * Les écouteurs du clavier d'ordinateur ne sont posés que lorsque le clavier est activé. Tant
 * qu'il l'est, `data-clavier-actif` est posé sur <html> : le survol sonore (`piano_son`) se tait.
 * Un clic sur une touche dessinée joue même clavier désactivé (geste explicite).
 * La synthèse est dans assets/audio/piano.js ; aucune requête réseau.
 *
 * Les textes viennent du gabarit par des valeurs Stimulus, déjà traduits : libellés du bouton
 * (`libelle-active`, `libelle-inactive`), mot « Maj » (`libelle-maj`) et noms des douze notes d'une
 * octave (`notes`, de Do à Si), dont se servent les `title` des touches.
 */

const VELOCITE = 0.85;

// Pavé numérique : mêmes notes que la rangée des chiffres (les AZERTY y tapent souvent les chiffres).
const PAVE_NUMERIQUE = Object.fromEntries(
    Array.from({ length: 10 }, (_, chiffre) => [`Numpad${chiffre}`, `Digit${chiffre}`]),
);

// Libellés par défaut (AZERTY) des touches de lettres, par position physique ; les chiffres
// s'affichent tels quels, quelle que soit la disposition.
const AZERTY = {
    KeyQ: 'A', KeyW: 'Z', KeyE: 'E', KeyR: 'R', KeyT: 'T', KeyY: 'Y', KeyU: 'U', KeyI: 'I', KeyO: 'O', KeyP: 'P',
    KeyA: 'Q', KeyS: 'S', KeyD: 'D', KeyF: 'F', KeyG: 'G', KeyH: 'H', KeyJ: 'J', KeyK: 'K', KeyL: 'L',
};

/** Libellé d'une position physique : le chiffre pour la rangée des chiffres, sinon la lettre connue. */
function libelleDe(code, lettres) {
    if (/^Digit[0-9]$/.test(code)) {
        return code.slice(5);
    }
    return lettres.get(code) ?? '';
}

export default class extends Controller {
    static targets = ['bouton', 'libelle', 'touche', 'etiquette', 'lettre', 'pedale', 'defilement'];
    static values = {
        longueur: { type: Number, default: 212 },
        forme: { type: String, default: 'queue' },
        libelleActive: String,
        libelleInactive: String,
        libelleMaj: String,
        notes: Array,
    };

    connect() {
        this.actif = false;
        this.pedale = false;
        this.tenues = new Map(); // identifiant (code ou pointeur) -> { note, touche }
        this.enAttente = []; // notes relâchées pendant la pédale
        this.surToucheBas = this.surToucheBas.bind(this);
        this.surToucheHaut = this.surToucheHaut.bind(this);
        this.toutRelacher = this.toutRelacher.bind(this);
        this.surVisibilite = this.surVisibilite.bind(this);
        // Correspondance position physique -> touche dessinée, lue dans le HTML.
        this.blanches = new Map(); // code -> touche blanche
        this.noires = new Map(); // code (de la blanche à gauche) -> touche noire, avec Maj
        this.toucheTargets.forEach((touche) => {
            // Position de la touche noire posée par le CSSOM (un attribut style serait refusé par la CSP).
            if (touche.dataset.pos) {
                touche.style.setProperty('--pos', touche.dataset.pos);
            }
            if (touche.dataset.code) {
                this.blanches.set(touche.dataset.code, touche);
            }
            if (touche.dataset.codeMaj) {
                this.noires.set(touche.dataset.codeMaj, touche);
            }
        });
        // Lettres affichées par position physique : AZERTY, remplacées si la disposition est connue.
        this.lettres = new Map(Object.entries(AZERTY));

        this.majEtiquettes();
        this.chargerDisposition();
    }

    disconnect() {
        this.desactiver();
        this.toutRelacher();
    }

    // --- Activation ---------------------------------------------------------------------

    basculer() {
        if (this.actif) {
            this.desactiver();
        } else {
            this.activer();
        }
    }

    activer() {
        if (this.actif) {
            return;
        }
        this.actif = true;
        couper(); // éteint un éventuel arpège de survol en cours
        document.documentElement.setAttribute('data-clavier-actif', '');
        window.addEventListener('keydown', this.surToucheBas);
        window.addEventListener('keyup', this.surToucheHaut);
        window.addEventListener('blur', this.toutRelacher);
        document.addEventListener('visibilitychange', this.surVisibilite);
        this.majBouton();
    }

    desactiver() {
        window.removeEventListener('keydown', this.surToucheBas);
        window.removeEventListener('keyup', this.surToucheHaut);
        window.removeEventListener('blur', this.toutRelacher);
        document.removeEventListener('visibilitychange', this.surVisibilite);
        if (this.actif) {
            this.actif = false;
            document.documentElement.removeAttribute('data-clavier-actif');
            this.toutRelacher();
            this.majBouton();
        }
    }

    majBouton() {
        if (!this.hasBoutonTarget) {
            return;
        }
        this.boutonTarget.setAttribute('aria-pressed', this.actif ? 'true' : 'false');
        if (this.hasLibelleTarget) {
            this.libelleTarget.textContent = this.actif ? this.libelleActiveValue : this.libelleInactiveValue;
        }
    }

    // --- Clavier d'ordinateur -----------------------------------------------------------

    /** Ctrl, Alt et Meta laissent passer les raccourcis du navigateur (Maj, lui, sert aux notes noires). */
    ignorer(evenement) {
        if (evenement.ctrlKey || evenement.altKey || evenement.metaKey) {
            return true;
        }
        const cible = evenement.target;
        return cible instanceof Element && cible.closest('input, textarea, select, [contenteditable]') !== null;
    }

    surToucheBas(evenement) {
        if (this.ignorer(evenement)) {
            return;
        }
        const code = evenement.code; // position physique : identifiant de la note tenue
        const position = PAVE_NUMERIQUE[code] ?? code; // position équivalente sur le clavier dessiné
        const estNote = this.blanches.has(position);
        if (!estNote && code !== 'Space' && code !== 'Escape') {
            return;
        }
        evenement.preventDefault();
        if (evenement.repeat) {
            return;
        }

        if (estNote) {
            // `repeat` est faux : la touche a été relâchée puis réenfoncée. Si elle est encore
            // marquée tenue, son `keyup` s'est perdu ; on la relâche avant de la rejouer (sinon
            // elle resterait muette jusqu'à un `keyup` qui ne viendra plus).
            this.relacherId(code);
            // Maj : la noire juste au-dessus ; la blanche elle-même s'il n'y en a pas (Mi, Si, Do 6).
            const touche = (evenement.shiftKey ? this.noires.get(position) : undefined) ?? this.blanches.get(position);
            this.presser(code, touche);
            this.rendreVisible(touche);
        } else if (code === 'Space') {
            this.pedale = true;
            this.majPedale();
        } else {
            this.desactiver();
        }
    }

    surToucheHaut(evenement) {
        const code = evenement.code;
        // Relâchement toujours pris en compte pour une note tenue (même si Ctrl/Maj a changé entre-temps),
        // sinon la note resterait bloquée.
        if (this.tenues.has(code)) {
            evenement.preventDefault();
            this.relacherId(code);
        } else if (code === 'Space') {
            // Pédale toujours relevée au relâchement, même avec Ctrl/Alt enfoncé entre-temps
            // (sinon elle resterait bloquée et toutes les notes s'accumuleraient).
            if (!this.ignorer(evenement)) {
                evenement.preventDefault(); // évite le « clic » d'un bouton focalisé
            }
            this.pedale = false;
            this.majPedale();
            this.enAttente.splice(0).forEach((note) => note.relacher());
        }
    }

    surVisibilite() {
        if (document.hidden) {
            this.toutRelacher();
        }
    }

    // --- Souris / toucher ---------------------------------------------------------------

    pointerBas(evenement) {
        const touche = evenement.currentTarget;
        // Pas de capture implicite du toucher : permet de glisser d'une touche à l'autre.
        try {
            touche.releasePointerCapture(evenement.pointerId);
        } catch (e) {
            // Pas de capture à relâcher.
        }
        if (evenement.pointerType === 'mouse' && evenement.button !== 0) {
            return;
        }
        evenement.preventDefault(); // pas de sélection de texte, pas de souris émulée
        this.presser(`p${evenement.pointerId}`, touche);
    }

    pointerEntre(evenement) {
        // Glissement avec le bouton (ou le doigt) enfoncé depuis une autre touche.
        if (evenement.buttons & 1) {
            this.presser(`p${evenement.pointerId}`, evenement.currentTarget);
        }
    }

    pointerHaut(evenement) {
        this.relacherId(`p${evenement.pointerId}`);
    }

    // --- Notes --------------------------------------------------------------------------

    presser(id, touche) {
        const actuelle = this.tenues.get(id);
        if (actuelle) {
            if (actuelle.touche === touche) {
                return;
            }
            this.relacherId(id); // glissement vers une autre touche
        }
        const midi = Number(touche.dataset.note);
        const frequence = 440 * 2 ** ((midi - 69) / 12);
        const note = jouerNote(frequence, this.longueurValue, { velocite: VELOCITE, forme: this.formeValue });
        touche.classList.add('is-active');
        this.tenues.set(id, { note, touche });
    }

    relacherId(id) {
        const tenue = this.tenues.get(id);
        if (!tenue) {
            return;
        }
        this.tenues.delete(id);
        // Une autre pression peut encore tenir la même touche dessinée.
        if (![...this.tenues.values()].some((t) => t.touche === tenue.touche)) {
            tenue.touche.classList.remove('is-active');
        }
        if (this.pedale) {
            this.enAttente.push(tenue.note);
        } else {
            tenue.note.relacher();
        }
    }

    toutRelacher() {
        this.pedale = false;
        this.majPedale();
        [...this.tenues.keys()].forEach((id) => this.relacherId(id));
        this.enAttente.splice(0).forEach((note) => note.relacher());
        this.toucheTargets.forEach((t) => t.classList.remove('is-active'));
    }

    majPedale() {
        if (this.hasPedaleTarget) {
            this.pedaleTarget.classList.toggle('is-active', this.pedale);
        }
    }

    // --- Libellés et défilement ---------------------------------------------------------

    /** Écrit sur chaque touche sa lettre (blanche) ou « ⇧ » + la lettre de la blanche à gauche (noire), et son `title`. */
    majEtiquettes() {
        this.toucheTargets.forEach((touche) => {
            const maj = touche.dataset.codeMaj !== undefined;
            const libelle = libelleDe(maj ? touche.dataset.codeMaj : (touche.dataset.code ?? ''), this.lettres);
            const etiquette = touche.querySelector('[data-clavier-target="etiquette"]');
            if (etiquette) {
                // Deux lignes pour une noire (saut de ligne conservé par la feuille de style).
                etiquette.textContent = libelle === '' ? '' : maj ? `⇧\n${libelle}` : libelle;
            }
            const nom = this.nomDeNote(Number(touche.dataset.note)) || (touche.getAttribute('aria-label') ?? '');
            if (libelle !== '') {
                touche.title = `${nom} — ${maj ? `${this.libelleMajValue} + ` : ''}${libelle}`;
            }
        });
    }

    /** Nom traduit d'une note (ex. « Do 2 » pour le MIDI 36), à partir des noms transmis par le gabarit ; '' s'ils manquent. */
    nomDeNote(midi) {
        const nom = this.notesValue[midi % 12];
        return nom === undefined ? '' : `${nom} ${Math.floor(midi / 12) - 1}`;
    }

    /** Fait défiler doucement le clavier si la touche jouée est hors de la partie visible (jamais la page). */
    rendreVisible(touche) {
        if (!this.hasDefilementTarget) {
            return;
        }
        const conteneur = this.defilementTarget;
        if (conteneur.scrollWidth <= conteneur.clientWidth) {
            return;
        }
        const gauche = touche.offsetLeft;
        const droite = gauche + touche.offsetWidth;
        if (gauche >= conteneur.scrollLeft && droite <= conteneur.scrollLeft + conteneur.clientWidth) {
            return; // déjà visible
        }
        const cible = gauche + touche.offsetWidth / 2 - conteneur.clientWidth / 2;
        const reduit = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        conteneur.scrollTo({ left: Math.max(0, cible), behavior: reduit ? 'auto' : 'smooth' });
    }

    /** Remplace les lettres AZERTY par celles de la disposition réelle, si le navigateur la donne. */
    chargerDisposition() {
        if (!navigator.keyboard || typeof navigator.keyboard.getLayoutMap !== 'function') {
            return;
        }
        navigator.keyboard
            .getLayoutMap()
            .then((disposition) => {
                const formater = (valeur) => (/^[a-z]$/.test(valeur) ? valeur.toUpperCase() : valeur);
                Object.keys(AZERTY).forEach((code) => {
                    const valeur = disposition.get(code);
                    if (valeur) {
                        this.lettres.set(code, formater(valeur));
                    }
                });
                // Aide : lettres uniquement (les chiffres n'ont pas de `data-code`).
                this.lettreTargets.forEach((element) => {
                    const valeur = this.lettres.get(element.dataset.code);
                    if (valeur) {
                        element.textContent = valeur;
                    }
                });
                this.majEtiquettes();
            })
            .catch(() => {
                // Disposition indisponible : on garde les libellés AZERTY.
            });
    }
}
