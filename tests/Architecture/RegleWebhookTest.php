<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use App\Kernel;
use App\Webhook\StripeRequestParser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Configuration du webhook de Stripe (ADR 0013 § 4) : route hors préfixe de langue, pare-feu sans état ni session,
 * traitement asynchrone hors dev et test, taille du corps limitée par nginx.
 */
final class RegleWebhookTest extends TestCase
{
    private static function racine(): string
    {
        return \dirname(__DIR__, 2);
    }

    #[Test]
    public function laRouteDuWebhookEstUniqueEtHorsDesPrefixesDeLangue(): void
    {
        $noyau = new Kernel('test', true);
        $noyau->boot();
        /** @var RouterInterface $routeur */
        $routeur = $noyau->getContainer()->get('router');
        $webhooks = array_filter($routeur->getRouteCollection()->all(), static fn ($route, $nom): bool => str_contains($nom, 'webhook'), \ARRAY_FILTER_USE_BOTH);
        $noyau->shutdown();

        self::assertSame(['_webhook_controller'], array_keys($webhooks), 'Une seule route, sans exemplaire /en ni /ja : Stripe appelle une adresse fixe.');
        self::assertSame('/webhook/{type}', $webhooks['_webhook_controller']->getPath());
    }

    #[Test]
    public function lePareFeuDuWebhookEstSansEtatNiSessionEtPrecedeLePareFeuPrincipal(): void
    {
        $pareFeux = Yaml::parseFile(self::racine().'/config/packages/security.yaml')['security']['firewalls'];

        self::assertArrayHasKey('webhook', $pareFeux);
        self::assertSame('^/webhook/', $pareFeux['webhook']['pattern']);
        self::assertTrue($pareFeux['webhook']['stateless']);
        self::assertFalse($pareFeux['webhook']['security']);
        self::assertLessThan(array_search('main', array_keys($pareFeux), true), array_search('webhook', array_keys($pareFeux), true), '`main` est lazy : le pare-feu du webhook doit passer avant lui.');
    }

    #[Test]
    public function leWebhookEstConfigureAvecLeParseurMaisonEtLeSecretDeLEnvironnement(): void
    {
        $stripe = Yaml::parseFile(self::racine().'/config/packages/framework.yaml')['framework']['webhook']['routing']['stripe'];

        self::assertSame(StripeRequestParser::class, $stripe['service']);
        self::assertSame('%env(string:STRIPE_WEBHOOK_SECRET)%', $stripe['secret']);
    }

    #[Test]
    public function lesEvenementsStripeSontAsynchronesHorsDevEtTestEtSynchronesEnDevEtTest(): void
    {
        $messenger = Yaml::parseFile(self::racine().'/config/packages/messenger.yaml');
        $message = 'Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage';

        self::assertSame('async', $messenger['framework']['messenger']['routing'][$message]);
        self::assertSame('sync', $messenger['when@dev']['framework']['messenger']['routing'][$message]);
        self::assertSame('sync', $messenger['when@test']['framework']['messenger']['routing'][$message]);
    }

    #[Test]
    public function nginxLimiteLaTailleDuCorpsDuWebhookEnDevEtEnPreproduction(): void
    {
        foreach (['/docker/nginx/default.conf', '/docker/nginx/prod/default.conf.template'] as $fichier) {
            self::assertMatchesRegularExpression(
                '#location = /webhook/stripe \{[^}]*client_max_body_size 256k;#',
                (string) file_get_contents(self::racine().$fichier),
                $fichier,
            );
        }
    }

    #[Test]
    public function leSecretDuWebhookEstVideDansLeDepotEtFactice_EnTest(): void
    {
        self::assertMatchesRegularExpression('/^STRIPE_WEBHOOK_SECRET=$/m', (string) file_get_contents(self::racine().'/.env'), 'Aucun secret réel dans le dépôt.');
        self::assertMatchesRegularExpression('/^STRIPE_WEBHOOK_SECRET=whsec_test_/m', (string) file_get_contents(self::racine().'/.env.test'));
    }

    #[Test]
    public function laRegleDesJournauxCouvreLesDossiersDePaiementEtDeWebhook(): void
    {
        // RegleJournauxTest parcourt tout `src/` : ces dossiers doivent y rester.
        self::assertDirectoryExists(self::racine().'/src/Payment');
        self::assertDirectoryExists(self::racine().'/src/Webhook');
    }
}
