<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Category;
use App\Entity\Product;
use App\Enum\Langue;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

/**
 * Contenu saisi en base (noms et descriptions des pianos, noms des catégories) dans la langue courante, avec
 * repli sur le français (ADR 0010 § 2). La langue courante est celle du traducteur : requête, ou
 * `LocaleSwitcher` pour un email envoyé hors requête.
 */
final class ContenuTraduitExtension
{
    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[AsTwigFilter('nom_traduit')]
    public function nom(Product|Category $entite): string
    {
        return (string) $entite->getLocalizedName($this->langue());
    }

    #[AsTwigFilter('description_traduite')]
    public function description(Product $produit): string
    {
        return (string) $produit->getLocalizedDescription($this->langue());
    }

    /**
     * Code de la langue réellement affichée pour le nom (« fr » en cas de repli) : valeur de l'attribut `lang`.
     */
    #[AsTwigFunction('lang_du_nom')]
    public function langueDuNom(Product|Category $entite): string
    {
        return $entite->getLangueDuNom($this->langue())->value;
    }

    #[AsTwigFunction('lang_de_la_description')]
    public function langueDeLaDescription(Product $produit): string
    {
        return $produit->getLangueDeLaDescription($this->langue())->value;
    }

    private function langue(): Langue
    {
        return Langue::depuisCode($this->translator->getLocale());
    }
}
