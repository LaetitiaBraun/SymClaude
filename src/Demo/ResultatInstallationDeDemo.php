<?php

declare(strict_types=1);

namespace App\Demo;

final readonly class ResultatInstallationDeDemo
{
    public function __construct(
        public int $categoriesCreees,
        public int $pianosCrees,
        public int $pianosIgnores,
    ) {
    }
}
