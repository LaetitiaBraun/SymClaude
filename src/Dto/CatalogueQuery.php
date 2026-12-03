<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Paramètres de la liste du catalogue (`?page=N`), validés par #[MapQueryString].
 */
readonly class CatalogueQuery
{
    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(100000)]
        public int $page = 1,
    ) {
    }
}
