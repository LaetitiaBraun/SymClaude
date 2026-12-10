<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\Langue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Contenu traduit (ADR 0010 § 2) : accesseurs localisés avec repli sur le français, langue de la commande,
 * snapshot dans la langue de la commande.
 */
#[CoversClass(Product::class)]
#[CoversClass(Category::class)]
#[CoversClass(Order::class)]
#[CoversClass(OrderItem::class)]
final class ContenuTraduitTest extends TestCase
{
    private function piano(?string $nomEn = 'Concert grand', ?string $nomJa = 'コンサートグランド'): Product
    {
        return (new Product())
            ->setName('Grand queue')
            ->setDescription('Description française.')
            ->setNameEn($nomEn)
            ->setNameJa($nomJa)
            ->setDescriptionEn('English description.')
            ->setDescriptionJa('日本語の説明です。');
    }

    #[Test]
    public function lesAccesseursRenvoientLaTraductionDeLaLangue(): void
    {
        $piano = $this->piano();

        self::assertSame('Grand queue', $piano->getLocalizedName(Langue::Francais));
        self::assertSame('Concert grand', $piano->getLocalizedName(Langue::Anglais));
        self::assertSame('コンサートグランド', $piano->getLocalizedName(Langue::Japonais));
        self::assertSame('Description française.', $piano->getLocalizedDescription(Langue::Francais));
        self::assertSame('English description.', $piano->getLocalizedDescription(Langue::Anglais));
        self::assertSame('日本語の説明です。', $piano->getLocalizedDescription(Langue::Japonais));
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function traductionsVides(): iterable
    {
        yield 'null' => [null];
        yield 'chaîne vide' => [''];
        yield 'espaces' => ["  \t "];
    }

    #[Test]
    #[DataProvider('traductionsVides')]
    public function uneTraductionVideRepliSurLeFrancais(?string $vide): void
    {
        $piano = $this->piano($vide, $vide)->setDescriptionEn($vide)->setDescriptionJa($vide);

        foreach ([Langue::Anglais, Langue::Japonais] as $langue) {
            self::assertSame('Grand queue', $piano->getLocalizedName($langue));
            self::assertSame('Description française.', $piano->getLocalizedDescription($langue));
            self::assertSame(Langue::Francais, $piano->getLangueDuNom($langue), 'Le repli se signale par lang="fr".');
            self::assertSame(Langue::Francais, $piano->getLangueDeLaDescription($langue));
        }
    }

    #[Test]
    public function laLangueAffichageEstCelleDeLaTraductionQuandElleExiste(): void
    {
        $piano = $this->piano();

        self::assertSame(Langue::Anglais, $piano->getLangueDuNom(Langue::Anglais));
        self::assertSame(Langue::Japonais, $piano->getLangueDeLaDescription(Langue::Japonais));
    }

    #[Test]
    public function lesLanguesSansTraductionDuPiano(): void
    {
        self::assertSame([], $this->piano()->getLanguesSansTraduction());
        self::assertSame([Langue::Japonais], $this->piano('Concert grand', null)->getLanguesSansTraduction());
        self::assertSame([Langue::Anglais, Langue::Japonais], $this->piano(null, '')->getLanguesSansTraduction());
        // Description anglaise manquante alors que le français en a une : l'anglais est à compléter.
        self::assertSame([Langue::Anglais], $this->piano()->setDescriptionEn(null)->getLanguesSansTraduction());
        // Pas de description française : rien à traduire de ce côté.
        $sansDescription = $this->piano()->setDescription(null)->setDescriptionEn(null)->setDescriptionJa(null);
        self::assertSame([], $sansDescription->getLanguesSansTraduction());
    }

    #[Test]
    public function laCategorieRepliSurLeFrancaisEtListeLesManques(): void
    {
        $categorie = (new Category())->setName('Pianos à queue')->setNameEn('Grand pianos');

        self::assertSame('Grand pianos', $categorie->getLocalizedName(Langue::Anglais));
        self::assertSame('Pianos à queue', $categorie->getLocalizedName(Langue::Japonais), 'Repli sur le français.');
        self::assertSame('Pianos à queue', $categorie->getLocalizedName(Langue::Francais));
        self::assertSame(Langue::Francais, $categorie->getLangueDuNom(Langue::Japonais));
        self::assertSame([Langue::Japonais], $categorie->getLanguesSansTraduction());
    }

    #[Test]
    public function uneCommandeEstEnFrancaisParDefautEtGardeLaLangueDonnee(): void
    {
        self::assertSame(Langue::Francais, (new Order(new User()))->getLocale());
        self::assertSame(Langue::Japonais, (new Order(new User(), Langue::Japonais))->getLocale());
    }

    #[Test]
    public function leSnapshotCopieLeNomDansLaLangueDeLaCommande(): void
    {
        $piano = $this->piano()->setPriceInCents(1_650_000);

        $anglaise = (new Order(new User(), Langue::Anglais))->addItem($piano, 1);
        $japonaise = (new Order(new User(), Langue::Japonais))->addItem($piano, 1);
        $francaise = (new Order(new User()))->addItem($piano, 1);

        self::assertSame('Concert grand', $anglaise->getProductName());
        self::assertSame('コンサートグランド', $japonaise->getProductName());
        self::assertSame('Grand queue', $francaise->getProductName());
    }

    #[Test]
    public function leSnapshotRepliSurLeFrancaisSansTraduction(): void
    {
        $ligne = (new Order(new User(), Langue::Japonais))->addItem($this->piano(null, null), 1);

        self::assertSame('Grand queue', $ligne->getProductName());
    }

    #[Test]
    public function leSnapshotNeSuitPasUnChangementDeNomOuDeTraduction(): void
    {
        $piano = $this->piano();
        $ligne = (new Order(new User(), Langue::Anglais))->addItem($piano, 1);

        $piano->setNameEn('Renamed')->setName('Autre nom');

        self::assertSame('Concert grand', $ligne->getProductName(), 'Le snapshot reste celui de l\'achat.');
    }
}
