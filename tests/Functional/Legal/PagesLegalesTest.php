<?php

declare(strict_types=1);

namespace App\Tests\Functional\Legal;

use App\Controller\LegalController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

#[CoversClass(LegalController::class)]
final class PagesLegalesTest extends WebTestCase
{
    protected function tearDown(): void
    {
        // Retour aux valeurs par défaut de .env (hébergeur vide).
        foreach (['HEBERGEUR_NOM', 'HEBERGEUR_ADRESSE'] as $variable) {
            putenv($variable.'=');
            $_ENV[$variable] = $_SERVER[$variable] = '';
        }
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pages(): iterable
    {
        yield 'mentions légales' => ['/mentions-legales'];
        yield 'données personnelles' => ['/donnees-personnelles'];
    }

    #[Test]
    #[DataProvider('pages')]
    public function laPageRepondEnClairPourUnVisiteurAnonymeEtNommeLEditrice(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertResponseIsSuccessful('La page doit être publique.');
        $contenu = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Laetitia Braun', $contenu, 'Le nom de l\'éditrice doit figurer.');
        self::assertStringContainsString('laetitia.pianiste@gmail.com', $contenu, 'L\'email de contact doit figurer.');
    }

    #[Test]
    public function laPageDonneesPersonnellesCiteLAutoriteDeProtectionDesDonnees(): void
    {
        $client = static::createClient();
        $client->request('GET', '/donnees-personnelles');

        self::assertStringContainsString('APD', (string) $client->getResponse()->getContent(), 'L\'autorité de contrôle (APD) doit être citée.');
    }

    #[Test]
    #[DataProvider('pages')]
    public function aucuneSessionNEstDemarree(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertSame([], $client->getCookieJar()->all(), 'Aucun cookie (de session ou autre) ne doit être posé.');
        self::assertCount(0, $client->getResponse()->headers->getCookies(), 'La réponse ne doit définir aucun cookie.');
    }

    #[Test]
    #[DataProvider('pages')]
    public function sansHebergeurUnTexteProvisoireEstAffiche(string $url): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        self::assertStringContainsString('en cours de sélection', (string) $client->getResponse()->getContent(), 'Hébergeur vide : texte provisoire attendu.');
    }

    #[Test]
    #[DataProvider('pages')]
    public function unHebergeurRenseigneEstAfficheAvecSonAdresse(string $url): void
    {
        putenv('HEBERGEUR_NOM=Hébergeur Testville');
        putenv('HEBERGEUR_ADRESSE=1 rue des Essais, 75000 Paris');
        $_ENV['HEBERGEUR_NOM'] = $_SERVER['HEBERGEUR_NOM'] = 'Hébergeur Testville';
        $_ENV['HEBERGEUR_ADRESSE'] = $_SERVER['HEBERGEUR_ADRESSE'] = '1 rue des Essais, 75000 Paris';

        $client = static::createClient();
        $client->request('GET', $url);

        $contenu = html_entity_decode((string) $client->getResponse()->getContent());
        self::assertStringContainsString('Hébergeur Testville', $contenu, 'Le nom de l\'hébergeur doit s\'afficher.');
        self::assertStringContainsString('1 rue des Essais, 75000 Paris', $contenu, 'L\'adresse de l\'hébergeur doit s\'afficher.');
        self::assertStringNotContainsString('en cours de sélection', $contenu, 'Le texte provisoire ne doit plus apparaître.');
    }

    #[Test]
    public function lePiedDePageDuCatalogueLieLesDeuxPages(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/', [], [], ['HTTP_ACCEPT_LANGUAGE' => 'fr']);

        self::assertCount(1, $crawler->filter('footer a[href="/mentions-legales"]'), 'Lien vers les mentions légales attendu dans le pied de page.');
        self::assertCount(1, $crawler->filter('footer a[href="/donnees-personnelles"]'), 'Lien vers les données personnelles attendu dans le pied de page.');
    }

    #[Test]
    public function laPageDInscriptionLieLaPageDonneesPersonnelles(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/inscription');

        self::assertResponseIsSuccessful();
        self::assertGreaterThanOrEqual(1, $crawler->filter('main a[href="/donnees-personnelles"], p.form-links a[href="/donnees-personnelles"]')->count(), 'L\'inscription doit renvoyer vers la page données personnelles.');
    }

    /**
     * @return iterable<string, array{string, string, string, string}> chemin, langue, texte d'avertissement, chemin français
     */
    public static function pagesTraduites(): iterable
    {
        yield 'mentions en' => ['/en/mentions-legales', 'en', 'only the French version is authoritative', '/mentions-legales'];
        yield 'mentions ja' => ['/ja/mentions-legales', 'ja', '法的効力を持つのはフランス語版のみ', '/mentions-legales'];
        yield 'données en' => ['/en/donnees-personnelles', 'en', 'only the French version is authoritative', '/donnees-personnelles'];
        yield 'données ja' => ['/ja/donnees-personnelles', 'ja', '法的効力を持つのはフランス語版のみ', '/donnees-personnelles'];
    }

    #[Test]
    #[DataProvider('pagesTraduites')]
    public function lesVersionsTraduitesAvertissentEtRenvoientVersLeFrancais(string $url, string $langue, string $avertissement, string $urlFrancaise): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSame($langue, $crawler->filter('html')->attr('lang'));
        self::assertStringContainsString($avertissement, $crawler->filter('.legal__avertissement')->text());
        self::assertSame($urlFrancaise, $crawler->filter('.legal__avertissement a[hreflang="fr"]')->attr('href'));
        $contenu = (string) $client->getResponse()->getContent();
        self::assertStringContainsString('Laetitia Braun', $contenu);
        self::assertStringContainsString('laetitia.pianiste@gmail.com', $contenu);
    }

    #[Test]
    public function laVersionJaponaiseSignaleLAbsenceDeRelectureParUnLocuteurNatif(): void
    {
        $client = static::createClient();
        foreach (['/ja/mentions-legales', '/ja/donnees-personnelles'] as $url) {
            $crawler = $client->request('GET', $url);
            self::assertStringContainsString('ネイティブスピーカーによる確認を受けていません', $crawler->filter('.legal__avertissement')->text(), $url);
        }
    }

    #[Test]
    public function laVersionFrancaiseNAPasDAvertissementDeTraduction(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/mentions-legales');

        self::assertSame('fr', $crawler->filter('html')->attr('lang'));
        self::assertCount(0, $crawler->filter('.legal__avertissement'));
    }

    #[Test]
    #[DataProvider('pagesTraduites')]
    public function sansHebergeurLeTexteProvisoireEstAfficheDansChaqueLangue(string $url, string ...$autres): void
    {
        $client = static::createClient();
        $client->request('GET', $url);

        $contenu = (string) $client->getResponse()->getContent();
        self::assertTrue(
            str_contains($contenu, 'being selected') || str_contains($contenu, '選定中'),
            'Hébergeur vide : texte provisoire attendu.',
        );
    }

    #[Test]
    #[DataProvider('pagesTraduites')]
    public function unHebergeurRenseigneEstAfficheDansChaqueLangue(string $url, string ...$autres): void
    {
        foreach (['HEBERGEUR_NOM' => 'Hébergeur Testville', 'HEBERGEUR_ADRESSE' => '1 rue des Essais, 75000 Paris'] as $cle => $valeur) {
            putenv($cle.'='.$valeur);
            $_ENV[$cle] = $_SERVER[$cle] = $valeur;
        }
        $client = static::createClient();
        $client->request('GET', $url);

        $contenu = html_entity_decode((string) $client->getResponse()->getContent());
        self::assertStringContainsString('Hébergeur Testville', $contenu);
        self::assertStringContainsString('1 rue des Essais, 75000 Paris', $contenu);
    }

    #[Test]
    public function laPageDonneesPersonnellesMentionneLeCookieLangueDansLesTroisLangues(): void
    {
        $client = static::createClient();
        foreach (['/donnees-personnelles' => ['1 an', 'langue'], '/en/donnees-personnelles' => ['1 year', 'langue'], '/ja/donnees-personnelles' => ['1年', 'langue']] as $url => $attendus) {
            $crawler = $client->request('GET', $url);
            $ligne = $crawler->filter('td:contains("langue")')->closest('tr');
            self::assertCount(1, $ligne, $url);
            self::assertStringContainsString($attendus[0], $ligne->text(), $url);
        }
    }
}
