<?php

declare(strict_types=1);

namespace App\Enum;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * États d'une commande ; les valeurs sont les noms de places du workflow `order_process`.
 * Aucune logique de transition ici : elle relève du workflow.
 *
 * Traduisible : le libellé affiché (clés `commande.statut.*` du domaine `messages`) s'obtient par `|trans` en Twig
 * ou par `$translator->trans($statut)` en PHP, dans la langue de la requête.
 */
enum OrderStatus: string implements TranslatableInterface
{
    case Cart = 'cart';
    case PendingPayment = 'pending_payment';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('commande.statut.'.$this->value, [], null, $locale);
    }
}
