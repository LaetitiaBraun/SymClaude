<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Variation signée du stock. Classe mutable : le composant Form la remplit champ par champ.
 */
final class AjustementStockData
{
    #[Assert\NotNull(message: 'Saisissez une variation.')]
    #[Assert\NotEqualTo(value: 0, message: 'La variation ne peut pas être nulle.')]
    #[Assert\Range(min: -10000, max: 10000, notInRangeMessage: 'La variation doit être comprise entre {{ min }} et {{ max }}.')]
    public ?int $delta = null;
}
