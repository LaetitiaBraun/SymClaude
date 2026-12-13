<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * La passerelle de paiement a refusé un remboursement. Le message est destiné à l'affichage : sans détail technique.
 */
final class RemboursementRefuseException extends \RuntimeException
{
}
