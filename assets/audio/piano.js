/*
 * Synthèse d'un son de piano avec Web Audio (aucun fichier audio, aucune dépendance) :
 * accord égrené, doux et résonant, avec une réverbération de salle générée dans le navigateur.
 *
 * Module partagé par `son_controller.js` (bouton de l'en-tête) et `piano_son_controller.js`
 * (cartes du catalogue, image de la page détail). Il garde l'état « son activé » (localStorage,
 * clé `son` = `on` / `off`, coupé par défaut) et l'unique AudioContext de la page.
 *
 * Il fournit aussi `jouerNote()` (notes tenues du clavier de `clavier_controller.js`), qui ne
 * dépend pas du bouton « son » : activer le clavier de la page vaut consentement.
 *
 * Politique d'autoplay : l'AudioContext n'est créé que pendant un geste de la visiteuse
 * (clic sur le bouton, ou premier pointerdown / keydown du document quand le son est déjà
 * mémorisé « on »). Avant cela, jouer() ne fait rien, sans erreur.
 */

const CLE = 'son';
const GAIN_MAX = 0.1;
const FONDU = 0.5; // s : extinction douce de l'accord précédent
const NIVEAU_NOTE = 0.05; // crête d'une note du clavier (somme des partiels, vélocité 1)

/*
 * Accords égrenés (demi-tons au-dessus de la fondamentale), doux et ouverts.
 * Le piano choisit le sien selon sa longueur, pour varier d'une carte à l'autre.
 */
const ACCORDS = [
    [0, 7, 11, 14, 16], // maj9 : fondamentale, quinte, septième majeure, neuvième, tierce
    [0, 7, 12, 14, 16], // add9
    [0, 7, 9, 14, 16],  // 6/9
];

let contexte = null;
let sortie = null; // chaîne commune : compresseur + réverbération
let bus = null; // gain de l'accord en cours

export function estActif() {
    try {
        return localStorage.getItem(CLE) === 'on';
    } catch (e) {
        return false;
    }
}

export function memoriser(actif) {
    try {
        localStorage.setItem(CLE, actif ? 'on' : 'off');
    } catch (e) {
        // Stockage indisponible : le choix vaut pour la page seulement (état non conservé).
    }
    if (!actif) {
        couper();
    }
}

/** À appeler depuis un geste utilisateur : crée ou réveille l'AudioContext. */
export function debloquer() {
    const Classe = window.AudioContext ?? window.webkitAudioContext;
    if (!Classe) {
        return null;
    }
    if (!contexte || contexte.state === 'closed') {
        contexte = new Classe();
        sortie = null; // la chaîne de sortie appartient à l'ancien contexte
        bus = null;
    }
    // « suspended » (avant geste, changement de périphérique audio) ou « interrupted » (Safari) :
    // on réveille à chaque geste, sinon les notes restent en file sans jamais sortir.
    if (contexte.state !== 'running') {
        contexte.resume().catch(() => {});
    }
    return contexte;
}

/** Atténue en fondu l'accord en cours (un seul accord à la fois). */
export function couper() {
    if (!bus || !contexte) {
        bus = null;
        return;
    }
    const gain = bus;
    const t = contexte.currentTime;
    gain.gain.cancelScheduledValues(t);
    gain.gain.setValueAtTime(gain.gain.value, t);
    gain.gain.setTargetAtTime(0, t, FONDU / 4);
    bus = null;
}

/** Réponse impulsionnelle synthétique d'une petite salle (bruit à déclin exponentiel). */
function reponseDeSalle(duree) {
    const taux = contexte.sampleRate;
    const longueur = Math.floor(taux * duree);
    const tampon = contexte.createBuffer(2, longueur, taux);
    let graine = 12345; // pseudo-aléatoire déterministe
    for (let canal = 0; canal < 2; canal++) {
        const donnees = tampon.getChannelData(canal);
        for (let i = 0; i < longueur; i++) {
            graine = (graine * 1103515245 + 12345) & 0x7fffffff;
            const bruit = graine / 0x3fffffff - 1;
            donnees[i] = bruit * (1 - i / longueur) ** 3;
        }
    }
    return tampon;
}

/** Chaîne de sortie partagée : sec + réverbération, puis compresseur doux (sécurité). */
function chaineDeSortie() {
    if (sortie) {
        return sortie;
    }
    // Simple garde-fou contre la saturation. Le genou par défaut (30 dB) faisait compresser dès
    // −33 dB : une note jouée pendant que d'autres résonnaient (pédale, accords) était écrasée
    // au point de paraître muette. Genou étroit : seules les vraies crêtes sont réduites.
    const compresseur = contexte.createDynamicsCompressor();
    compresseur.threshold.value = -16;
    compresseur.knee.value = 8;
    compresseur.ratio.value = 4;
    compresseur.attack.value = 0.005;
    compresseur.release.value = 0.2;
    compresseur.connect(contexte.destination);

    const entree = contexte.createGain();
    const sec = contexte.createGain();
    sec.gain.value = 0.8;
    const reverb = contexte.createConvolver();
    reverb.buffer = reponseDeSalle(3.2);
    const humide = contexte.createGain();
    humide.gain.value = 0.35;

    entree.connect(sec).connect(compresseur);
    entree.connect(reverb).connect(humide).connect(compresseur);
    sortie = entree;
    return sortie;
}

/*
 * Piano droit (ADR 0011 § 5) : la cote est la hauteur H (100 à 140 cm). Elle donne une longueur
 * équivalente de 140 à 200 cm (registre et partiels), un son plus court et plus direct.
 * Valeurs à régler à l'oreille.
 */
const DROIT_HAUTEUR_MIN = 100;
const DROIT_HAUTEUR_MAX = 140;
const DROIT_LONGUEUR_EQUIVALENTE_MIN = 140;
const DROIT_LONGUEUR_EQUIVALENTE_ETENDUE = 60;
const DROIT_FACTEUR_DECLIN = 0.75;
const DROIT_AFFAIBLISSEMENT_EN_MOINS = 0.15; // retranché de l'exposant : harmoniques un peu plus présentes

/** Profil sonore d'un piano de cote `cote` cm (bornée) et de forme `forme` : registre, résonance, richesse. */
function profil(cote, forme = 'queue') {
    const droit = forme === 'droit';
    let l;
    if (droit) {
        const h = Number(cote) || 120;
        const hauteur = Math.min(1, Math.max(0, (h - DROIT_HAUTEUR_MIN) / (DROIT_HAUTEUR_MAX - DROIT_HAUTEUR_MIN)));
        l = DROIT_LONGUEUR_EQUIVALENTE_MIN + DROIT_LONGUEUR_EQUIVALENTE_ETENDUE * hauteur;
    } else {
        l = Math.min(310, Math.max(140, Number(cote) || 212));
    }
    const t = (l - 140) / 170; // 0 = crapaud, 1 = grand queue
    return {
        l,
        t,
        fondamentale: 130.81 * 2 ** ((280 - l) / 130),
        declin: (3 + t * 3) * (droit ? DROIT_FACTEUR_DECLIN : 1), // s
        nbPartiels: 4 + Math.round(t * 2),
        // harmoniques discrètes : son rond
        affaiblissement: 2.2 - t * 0.5 - (droit ? DROIT_AFFAIBLISSEMENT_EN_MOINS : 0),
    };
}

/**
 * Synthèse d'une note : partiels légèrement inharmoniques, attaque feutrée, déclin en deux temps,
 * filtre qui s'assombrit. Les deux premiers partiels sont doublés (deux « cordes » désaccordées :
 * chaleur et léger battement) ; les suivants, plus faibles, n'ont qu'un oscillateur, et chaque
 * partiel n'a qu'une enveloppe (coût divisé par deux environ, timbre inchangé à l'oreille).
 * `affaiblissement` : décroissance des harmoniques (1/n^a) ; `fondamentale` : facteur appliqué
 * au premier partiel. Les oscillateurs s'arrêtent d'eux-mêmes quand ils sont devenus inaudibles
 * et se déconnectent ; renvoie les oscillateurs et l'instant de fin.
 */
function creerCorde(destination, f0, t0, p, {
    niveau, dureeNote, nbPartiels, brillance, cible, affaiblissement = p.affaiblissement, fondamentale = 1,
}) {
    const amplitudes = Array.from({ length: nbPartiels }, (_, i) => (i === 0 ? fondamentale : (i + 1) ** -affaiblissement));
    const somme = amplitudes.reduce((a, b) => a + b, 0);

    // Filtre par note : brillant à l'attaque, puis s'assombrit.
    const filtre = contexte.createBiquadFilter();
    filtre.type = 'lowpass';
    filtre.Q.value = 0.3;
    filtre.frequency.setValueAtTime(brillance, t0);
    filtre.frequency.exponentialRampToValueAtTime(Math.max(1, cible), t0 + dureeNote * 0.6);
    filtre.connect(destination);

    const oscillateurs = [];
    for (let n = 1; n <= nbPartiels; n++) {
        const f = n * f0 * Math.sqrt(1 + 0.0003 * n * n); // légère inharmonicité
        if (f > 6000) {
            break;
        }
        const crete = niveau * (amplitudes[n - 1] / somme);
        const d = dureeNote / (1 + 0.6 * (n - 1));
        const desaccords = n <= 2 ? [-1.5, 1.5] : [0]; // cents
        const fin = t0 + 0.4 + d * 1.25; // environ −50 dB : inaudible

        const enveloppe = contexte.createGain();
        const pic = crete / desaccords.length;
        enveloppe.gain.setValueAtTime(0.0001, t0);
        enveloppe.gain.linearRampToValueAtTime(pic, t0 + 0.025); // attaque feutrée
        // Déclin en deux temps, comme une corde : chute rapide puis longue résonance.
        enveloppe.gain.setTargetAtTime(pic * 0.25, t0 + 0.025, 0.25);
        enveloppe.gain.setTargetAtTime(0.0001, t0 + 0.4, d / 4);
        enveloppe.connect(filtre);

        let restants = desaccords.length;
        desaccords.forEach((cents) => {
            const osc = contexte.createOscillator();
            osc.type = 'sine';
            osc.frequency.value = f;
            osc.detune.value = cents;
            osc.connect(enveloppe);
            // Libère le nœud dès la fin (arrêt naturel ou étouffoir).
            osc.onended = () => {
                osc.disconnect();
                restants--;
                if (restants === 0) {
                    enveloppe.disconnect();
                }
            };
            osc.start(t0);
            osc.stop(fin);
            oscillateurs.push(osc);
        });
    }

    return { oscillateurs, fin: t0 + 0.4 + dureeNote * 1.25 };
}

/**
 * Joue un accord égrené d'un piano de cote `cote` cm et de forme `forme` (`queue` ou `droit`) : plus il est long, plus c'est
 * grave, résonant et riche en harmoniques graves. Attaque feutrée, son qui s'assombrit en
 * résonant, deux cordes légèrement désaccordées par note.
 */
export function jouerArpege(cote, forme = 'queue') {
    if (!estActif() || !contexte || contexte.state !== 'running') {
        return;
    }
    couper();

    const p = profil(cote, forme);
    const accord = ACCORDS[Math.round(p.l) % ACCORDS.length];
    const ecart = 0.15; // s entre deux notes
    const debut = contexte.currentTime + 0.02;

    const gain = contexte.createGain();
    gain.gain.value = 1;
    gain.connect(chaineDeSortie());
    bus = gain;

    let fin = debut;

    accord.forEach((demiTons, rang) => {
        const f0 = p.fondamentale * 2 ** (demiTons / 12);
        const t0 = debut + rang * ecart + (rang % 2) * 0.012; // léger rubato
        const velocite = 1 - rang * 0.09; // les notes du haut plus légères
        const dureeNote = p.declin * (1 - rang * 0.06);

        const corde = creerCorde(gain, f0, t0, p, {
            niveau: (GAIN_MAX / accord.length) * velocite * 2,
            dureeNote,
            nbPartiels: p.nbPartiels,
            brillance: 1600 + (1 - p.t) * 900,
            cible: Math.max(400, f0 * 2),
        });
        fin = Math.max(fin, corde.fin);
    });

    // Libère les nœuds quand tout est fini (réverbération comprise).
    const courant = gain;
    window.setTimeout(() => {
        try {
            gain.disconnect();
        } catch (e) {
            // Déjà déconnecté.
        }
        if (bus === courant) {
            bus = null;
        }
    }, Math.ceil((fin - contexte.currentTime) * 1000) + 3500);
}

/*
 * Notes tenues (clavier de la page détail). Indépendantes du bouton « son » de l'en-tête
 * (activer le clavier vaut consentement) et de l'accord du survol : `couper()` ne les touche pas.
 */
const POLYPHONIE_MAX = 16; // notes non étouffées (tenues, pédale, résonance naturelle)
const NOTE_MUETTE = { relacher() {} };
const voixActives = []; // notes non étouffées, de la plus ancienne à la plus récente

/**
 * Joue une note de `frequence` Hz sur un piano de cote `cote` cm et de forme `forme` ; elle résonne jusqu'à
 * `relacher(amortissement)` (étouffoir : extinction en `amortissement` secondes, 0,3 par défaut)
 * ou, à défaut, jusqu'à la fin de sa résonance naturelle. Doit être appelée pendant un geste.
 */
export function jouerNote(frequence, cote, { velocite = 0.8, forme = 'queue' } = {}) {
    const f0 = Number(frequence);
    if (!(f0 > 0) || !debloquer()) {
        return NOTE_MUETTE;
    }

    const p = profil(cote, forme);
    const v = Math.min(1, Math.max(0.05, Number(velocite) || 0.8));
    const t0 = contexte.currentTime + 0.005;
    // Les graves résonnent plus longtemps que les aigus.
    const registre = Math.min(1.5, Math.max(0.55, (261.63 / f0) ** 0.35));
    const dureeNote = p.declin * 1.4 * registre;
    // Poids du grave : 1 au Do 2 (65 Hz) et en dessous, 0 au Do 4 (262 Hz) et au-dessus.
    const grave = 1 - Math.min(1, Math.max(0, Math.log2(f0 / 65.41) / 2));
    // Comme sur un vrai piano, la basse s'entend surtout par ses harmoniques (une fondamentale de
    // 65 à 90 Hz est inaudible sur des haut-parleurs d'ordinateur portable) : dans le grave, plus
    // de partiels, décroissance moins forte, fondamentale atténuée et filtre moins fermé. Dans
    // l'aigu, 4 partiels suffisent (les suivants dépassent vite 6 kHz ou sont inaudibles).
    const nbPartiels = f0 > 600 ? Math.min(4, p.nbPartiels) : Math.round(p.nbPartiels + grave * 5);
    const brillance = (1400 + (1 - p.t) * 700 + grave * 300 + Math.min(2500, f0 * 2.5)) * (0.7 + 0.3 * v);
    // Compensation de niveau par registre (sensibilité de l'oreille) : ×1,5 au Do 2, ×0,85 au Do 6.
    const compensation = Math.min(1.5, Math.max(0.85, (261.63 / f0) ** 0.3));

    const voix = contexte.createGain();
    voix.gain.value = 1;
    voix.connect(chaineDeSortie());

    const corde = creerCorde(voix, f0, t0, p, {
        niveau: NIVEAU_NOTE * v * compensation,
        dureeNote,
        nbPartiels,
        brillance,
        cible: Math.min(brillance, Math.max(700 + grave * 500, f0 * 2.5)),
        affaiblissement: Math.max(1, p.affaiblissement - grave * 0.9), // borné : reste doux
        fondamentale: 1 - grave * 0.5,
    });

    let terminee = false;
    let relachee = false;
    let minuterie = null;

    const retirerDesActives = () => {
        const rang = voixActives.indexOf(note);
        if (rang !== -1) {
            voixActives.splice(rang, 1);
        }
    };

    const terminer = () => {
        if (terminee) {
            return;
        }
        terminee = true;
        window.clearTimeout(minuterie);
        try {
            voix.disconnect();
        } catch (e) {
            // Déjà déconnecté.
        }
        retirerDesActives();
    };

    const note = {
        relacher(amortissement = 0.3) {
            if (relachee || terminee) {
                return;
            }
            relachee = true;
            // Une note étouffée s'éteint en moins d'une seconde : elle ne compte plus dans la
            // polyphonie (sinon le plafond étoufferait des notes encore tenues).
            retirerDesActives();
            const duree = Math.min(1, Math.max(0.05, Number(amortissement) || 0.3));
            const t = contexte.currentTime;
            voix.gain.cancelScheduledValues(t);
            voix.gain.setValueAtTime(voix.gain.value, t);
            voix.gain.setTargetAtTime(0, t, duree / 4);
            corde.oscillateurs.forEach((osc) => {
                try {
                    osc.stop(t + duree * 1.5 + 0.02);
                } catch (e) {
                    // Déjà arrêté.
                }
            });
            window.clearTimeout(minuterie);
            minuterie = window.setTimeout(terminer, duree * 1500 + 150);
        },
    };

    // Résonance naturelle terminée : libère les nœuds (réverbération comprise).
    minuterie = window.setTimeout(terminer, Math.ceil((corde.fin - contexte.currentTime) * 1000) + 3500);

    voixActives.push(note);
    // Plafond de polyphonie : la plus ancienne note encore tenue est étouffée.
    while (voixActives.length > POLYPHONIE_MAX) {
        voixActives.shift().relacher(0.12);
    }

    return note;
}

// Son déjà mémorisé « on » : le premier geste de la page réveille l'AudioContext.
function premierGeste() {
    if (estActif()) {
        debloquer();
    }
}
document.addEventListener('pointerdown', premierGeste, { passive: true });
document.addEventListener('keydown', premierGeste, { passive: true });
