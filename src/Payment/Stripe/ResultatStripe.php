<?php

declare(strict_types=1);

namespace App\Payment\Stripe;

/**
 * Issue du traitement d'un paiement autorisé chez Stripe (ADR 0013 § 4.1).
 */
enum ResultatStripe
{
    /** Transition `pay` appliquée et autorisation capturée. */
    case Paye;
    /** Événement rejoué : la commande est déjà payée avec ce PaymentIntent, rien à faire. */
    case DejaPaye;
    /** Autorisation libérée (commande annulée ou payée autrement, rupture de stock, écart de montant). */
    case Libere;
    /** Rien n'est appliqué mais la commande reste payable (quota de la démo, capture refusée). */
    case Differe;
    /** Événement sans suite : commande ou PaymentIntent introuvable, statut sans objet, mode réel. */
    case Ignore;
}
