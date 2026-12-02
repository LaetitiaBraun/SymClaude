<?php

declare(strict_types=1);

namespace App\Workflow;

/**
 * Clés du contexte passé à `WorkflowInterface::apply()` pour le workflow `order_process`.
 */
final class OrderContext
{
    /**
     * Les fabriques de démo et de test posent l'état sans effets de bord (ni décrément du stock,
     * ni email), car elles fixent elles-mêmes les stocks.
     */
    public const SANS_EFFETS = 'sans_effets';

    private function __construct()
    {
    }
}
