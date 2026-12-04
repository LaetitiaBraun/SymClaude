<?php

declare(strict_types=1);

namespace App\Tests\Functional\Security;

use PHPUnit\Framework\Attributes\Before;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Mime\Email;

/**
 * Outils communs aux tests d'authentification.
 * Les emails sont uniques à chaque test : le limiteur de tentatives (cache fichier, non remis à zéro
 * par ResetDatabase) est indexé par IP + identifiant, des adresses distinctes isolent donc les tests.
 */
trait AideAuthentification
{
    /**
     * Le limiteur de connexion utilise un cache fichier qui survit aux tests et aux exécutions :
     * outre la limite par (IP + identifiant), il existe une limite globale par IP (5 x max_attempts)
     * qui finit par bloquer toute la suite. On le vide donc avant chaque test.
     */
    #[Before]
    protected function viderLimiteurDeTentatives(): void
    {
        static::bootKernel();
        static::getContainer()->get('cache.rate_limiter')->clear();
        static::ensureKernelShutdown();
    }

    private static function emailUnique(): string
    {
        return 'client-'.bin2hex(random_bytes(6)).'@example.com';
    }

    private static function soumettreConnexion(KernelBrowser $client, string $email, string $motDePasse, bool $seSouvenir = false, ?string $jetonCsrf = null): Crawler
    {
        $client->request('GET', '/connexion');
        $formulaire = $client->getCrawler()->selectButton('Se connecter')->form();
        $formulaire['_username'] = $email;
        $formulaire['_password'] = $motDePasse;
        if ($seSouvenir) {
            $champ = $formulaire['_remember_me'];
            self::assertInstanceOf(ChoiceFormField::class, $champ);
            $champ->tick();
        }
        if (null !== $jetonCsrf) {
            $formulaire['_csrf_token'] = $jetonCsrf;
        }

        return $client->submit($formulaire);
    }

    private static function estAuthentifie(KernelBrowser $client): bool
    {
        $client->request('GET', '/compte');

        return 200 === $client->getResponse()->getStatusCode();
    }

    private static function extraireLien(Email $email, string $prefixe): string
    {
        $trouve = 1 === preg_match('#'.preg_quote($prefixe, '#').'[^\s"<>]*#', (string) $email->getTextBody(), $correspondances);
        self::assertTrue($trouve, 'Lien attendu dans le corps texte de l\'email.');

        return html_entity_decode($correspondances[0]);
    }
}
