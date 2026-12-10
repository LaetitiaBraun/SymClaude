<?php

declare(strict_types=1);

namespace App\Tests\Integration\Mailer;

use App\Entity\Order;
use App\Enum\Langue;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use App\Service\OrderConfirmationMailer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * Email de confirmation dans la langue de la commande, hors requête (ADR 0010 § 5) : sujet, corps, nom du piano
 * du snapshot et URL préfixée viennent de `Order::getLocale()`, jamais de la locale courante du processus.
 */
#[CoversClass(OrderConfirmationMailer::class)]
final class EmailConfirmationParLangueTest extends KernelTestCase
{
    use Factories;
    use MailerAssertionsTrait;
    use ResetDatabase;

    /**
     * @return iterable<string, array{Langue, string, string, string, string}>
     */
    public static function langues(): iterable
    {
        yield 'fr' => [Langue::Francais, 'Grand queue', 'confirmation de votre commande', 'Merci pour votre commande', 'http://localhost:8000/compte/commandes/'];
        yield 'en' => [Langue::Anglais, 'Concert grand', 'your order confirmation', 'Thank you for your order', 'http://localhost:8000/en/compte/commandes/'];
        yield 'ja' => [Langue::Japonais, 'コンサートグランド', 'ご注文の確認', 'ご注文ありがとうございます', 'http://localhost:8000/ja/compte/commandes/'];
    }

    #[Test]
    #[DataProvider('langues')]
    public function lEmailEstDansLaLangueDeLaCommandeMemeSiLaLocaleCouranteEstDifferente(Langue $langue, string $nomPiano, string $sujet, string $titre, string $urlAttendue): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        // Locale courante du processus : le français, comme dans un worker ou une passerelle de paiement.
        $conteneur->get('translator')->setLocale('fr');
        $commande = $this->commande($langue);

        $conteneur->get(OrderConfirmationMailer::class)->send($commande);

        $courriel = self::getMailerMessage(0);
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertStringContainsString($sujet, (string) $courriel->getSubject());
        self::assertStringContainsString($titre, (string) $courriel->getHtmlBody());
        self::assertStringContainsString($nomPiano, (string) $courriel->getHtmlBody(), 'Nom du piano : snapshot de la commande.');
        self::assertStringContainsString($nomPiano, (string) $courriel->getTextBody());
        $lien = $urlAttendue.$commande->getId()->toRfc4122();
        self::assertStringContainsString($lien, (string) $courriel->getHtmlBody(), 'Lien avec le préfixe de la langue de la commande.');
        self::assertStringContainsString($lien, (string) $courriel->getTextBody());
        self::assertSame('fr', $conteneur->get('translator')->getLocale(), 'La locale du processus est restaurée après l\'envoi.');
    }

    #[Test]
    public function lePrixDeLEmailJaponaisSuitLeFormatDeLaLangue(): void
    {
        self::bootKernel();
        $conteneur = self::getContainer();
        $conteneur->get('translator')->setLocale('fr');

        $conteneur->get(OrderConfirmationMailer::class)->send($this->commande(Langue::Japonais));

        $courriel = self::getMailerMessage(0);
        self::assertInstanceOf(TemplatedEmail::class, $courriel);
        self::assertStringContainsString('€16,500.00', (string) $courriel->getHtmlBody());
    }

    private function commande(Langue $langue): Order
    {
        $piano = ProductFactory::createOne([
            'category' => CategoryFactory::createOne(),
            'name' => 'Grand queue',
            'nameEn' => 'Concert grand',
            'nameJa' => 'コンサートグランド',
            'priceInCents' => 1_650_000,
            'stock' => 3,
        ]);

        // Order::__construct reçoit la langue ; la fabrique le permet par l'attribut `locale`.
        return OrderFactory::new(['locale' => $langue])
            ->avecLignes([[$piano, 1]])
            ->payee()
            ->create(['user' => UserFactory::createOne()]);
    }
}
