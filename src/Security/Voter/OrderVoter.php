<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Order;
use App\Entity\User;
use App\Enum\OrderStatus;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Une commande n'est visible que par sa propriétaire ; elle ne peut être payée que par elle,
 * tant qu'elle est en attente de paiement (seul état source de la transition `pay`).
 * Le workflow reste l'arbitre final : OrderTransitioner revérifie `can()` sous verrou.
 *
 * @extends Voter<string, Order>
 */
final class OrderVoter extends Voter
{
    public const VIEW = 'ORDER_VIEW';
    public const PAY = 'ORDER_PAY';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, [self::VIEW, self::PAY], true) && $subject instanceof Order;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || !$subject->getUser()->getId()->equals($user->getId())) {
            return false;
        }

        return self::PAY !== $attribute || OrderStatus::PendingPayment === $subject->getStatus();
    }
}
