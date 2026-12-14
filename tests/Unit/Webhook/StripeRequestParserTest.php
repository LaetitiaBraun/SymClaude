<?php

declare(strict_types=1);

namespace App\Tests\Unit\Webhook;

use App\Routing\PasserelleStripe;
use App\Webhook\StripeRequestParser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Signature et minimisation des webhooks Stripe (ADR 0013 § 4). Charges utiles signées dans le test avec un secret factice.
 */
#[CoversClass(StripeRequestParser::class)]
final class StripeRequestParserTest extends TestCase
{
    private const SECRET = 'whsec_test_factice';
    private const COMMANDE = '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    private int $maintenant;

    protected function setUp(): void
    {
        $this->maintenant = 1_800_000_000;
    }

    private function parseur(string $passerelle = 'stripe'): StripeRequestParser
    {
        return new StripeRequestParser(new MockClock('@'.$this->maintenant), new PasserelleStripe($passerelle));
    }

    /**
     * @param array<string, mixed> $surcharge
     */
    private function corps(array $surcharge = []): string
    {
        return json_encode(array_replace([
            'id' => 'evt_test_1',
            'object' => 'event',
            'type' => 'checkout.session.completed',
            'livemode' => false,
            'data' => ['object' => [
                'id' => 'cs_test_a1',
                'payment_intent' => 'pi_test_1',
                'amount_total' => 1_650_000,
                'currency' => 'eur',
                'status' => 'complete',
                'payment_status' => 'unpaid',
                'metadata' => ['commande' => self::COMMANDE, 'autre' => 'secret'],
                'customer_details' => ['email' => 'cliente@example.com', 'name' => 'Cliente Test', 'address' => ['country' => 'BE']],
                'customer_email' => 'cliente@example.com',
            ]],
        ], $surcharge), \JSON_THROW_ON_ERROR);
    }

    private static function signature(string $corps, string $secret, int $t): string
    {
        return hash_hmac('sha256', $t.'.'.$corps, $secret);
    }

    private function requete(string $corps, ?string $entete, string $type = 'application/json; charset=utf-8', string $methode = 'POST'): Request
    {
        $serveur = ['CONTENT_TYPE' => $type];
        if (null !== $entete) {
            $serveur['HTTP_STRIPE_SIGNATURE'] = $entete;
        }

        return Request::create('/webhook/stripe', $methode, [], [], [], $serveur, $corps);
    }

    private function signe(string $corps, ?int $t = null): Request
    {
        $t ??= $this->maintenant;

        return $this->requete($corps, \sprintf('t=%d,v1=%s', $t, self::signature($corps, self::SECRET, $t)));
    }

    private function statutDuRejet(Request $requete, string $secret = self::SECRET, string $passerelle = 'stripe'): int
    {
        try {
            $this->parseur($passerelle)->parse($requete, $secret);
        } catch (RejectWebhookException $e) {
            return $e->getStatusCode();
        }

        self::fail('Le webhook aurait dû être rejeté.');
    }

    #[Test]
    public function uneSignatureValideDonneUnEvenement(): void
    {
        $evenement = $this->parseur()->parse($this->signe($this->corps()), self::SECRET);

        self::assertInstanceOf(RemoteEvent::class, $evenement);
        self::assertSame('checkout.session.completed', $evenement->getName());
        self::assertSame('evt_test_1', $evenement->getId());
    }

    #[Test]
    public function plusieursSignaturesV1SontAcceptees_UneSeuleSuffit(): void
    {
        $corps = $this->corps();
        $t = $this->maintenant;
        $faux = str_repeat('a', 64);
        $entete = \sprintf('t=%d,v1=%s,v0=%s,v1=%s', $t, $faux, $faux, self::signature($corps, self::SECRET, $t));

        self::assertInstanceOf(RemoteEvent::class, $this->parseur()->parse($this->requete($corps, $entete), self::SECRET));

        // Pendant une rotation du secret, la bonne signature peut venir en premier.
        $entete = \sprintf('t=%d,v1=%s,v1=%s', $t, self::signature($corps, self::SECRET, $t), $faux);
        self::assertInstanceOf(RemoteEvent::class, $this->parseur()->parse($this->requete($corps, $entete), self::SECRET));
    }

    #[Test]
    public function unMauvaisSecretEstRejete(): void
    {
        $corps = $this->corps();
        $requete = $this->requete($corps, \sprintf('t=%d,v1=%s', $this->maintenant, self::signature($corps, 'whsec_autre', $this->maintenant)));

        self::assertSame(406, $this->statutDuRejet($requete));
    }

    #[Test]
    public function unCorpsModifieEstRejete(): void
    {
        $corps = $this->corps();
        $signature = self::signature($corps, self::SECRET, $this->maintenant);
        $falsifie = str_replace('1650000', '1', $corps);
        self::assertNotSame($corps, $falsifie);

        self::assertSame(406, $this->statutDuRejet($this->requete($falsifie, \sprintf('t=%d,v1=%s', $this->maintenant, $signature))));
    }

    #[Test]
    public function lHorodatageDansLaToleranceEstAccepteDesDeuxCotes(): void
    {
        foreach ([-300, -1, 0, 1, 300] as $ecart) {
            self::assertInstanceOf(
                RemoteEvent::class,
                $this->parseur()->parse($this->signe($this->corps(), $this->maintenant + $ecart), self::SECRET),
                \sprintf('Écart de %d s toléré.', $ecart),
            );
        }
    }

    #[Test]
    public function lHorodatageHorsToleranceEstRejeteDesDeuxCotes(): void
    {
        foreach ([-301, -3600, 301, 3600] as $ecart) {
            self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(), $this->maintenant + $ecart)), \sprintf('Écart de %d s refusé (rejeu ou horloge fausse).', $ecart));
        }
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function entetesInvalides(): iterable
    {
        $bon = str_repeat('a', 64);
        yield 'absent' => [null];
        yield 'vide' => [''];
        yield 'sans t' => ['v1='.$bon];
        yield 'sans v1' => ['t=1800000000'];
        yield 'seulement v0' => ['t=1800000000,v0='.$bon];
        yield 'v1 trop court' => ['t=1800000000,v1=abcd'];
        yield 'v1 non hexadécimal' => ['t=1800000000,v1='.str_repeat('z', 64)];
        yield 't non numérique' => ['t=hier,v1='.$bon];
        yield 'sans égal' => ['n importe quoi'];
        yield 'virgules seules' => [',,,'];
    }

    #[Test]
    #[DataProvider('entetesInvalides')]
    public function unEnteteAbsentOuMalformeEstRejete(?string $entete): void
    {
        self::assertSame(406, $this->statutDuRejet($this->requete($this->corps(), $entete)));
    }

    #[Test]
    public function unEnteteDontLaSignatureEstValideMaisSansHorodatageEstRejete(): void
    {
        $corps = $this->corps();
        $entete = 'v1='.self::signature($corps, self::SECRET, 0);

        self::assertSame(406, $this->statutDuRejet($this->requete($corps, $entete)));
    }

    #[Test]
    public function seulLePostEnJsonEstAccepte(): void
    {
        $corps = $this->corps();
        $entete = \sprintf('t=%d,v1=%s', $this->maintenant, self::signature($corps, self::SECRET, $this->maintenant));

        self::assertSame(406, $this->statutDuRejet($this->requete($corps, $entete, 'text/plain')));
        self::assertSame(406, $this->statutDuRejet($this->requete($corps, $entete, 'application/json', 'PUT')));
    }

    #[Test]
    public function leModeReelEstRejeteMemeSigne(): void
    {
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['livemode' => true]))));
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['livemode' => 'false']))), 'Ni chaîne, ni valeur absente : `false` strict.');

        $sans = json_decode($this->corps(), true);
        unset($sans['livemode']);
        self::assertSame(406, $this->statutDuRejet($this->signe(json_encode($sans, \JSON_THROW_ON_ERROR))));
    }

    #[Test]
    public function unCorpsSigneMaisIllisibleOuMalFormeEstRejete(): void
    {
        self::assertSame(406, $this->statutDuRejet($this->signe('pas du json')));
        self::assertSame(406, $this->statutDuRejet($this->signe('"texte"')));
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['id' => 'abc']))));
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['type' => 'Type Invalide']))));
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['data' => 'x']))));
    }

    #[Test]
    public function unTypeInconnuMaisDeFormeRaisonnableEstAccepteApresUneSignatureValide(): void
    {
        foreach (['v2.core.event_destination.ping', 'billing.credit_grant.created', 'a'] as $type) {
            $evenement = $this->parseur()->parse($this->signe($this->corps(['type' => $type])), self::SECRET);

            self::assertInstanceOf(RemoteEvent::class, $evenement);
            self::assertSame($type, $evenement->getName());
        }
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['type' => str_repeat('a', 101)]))));
        self::assertSame(406, $this->statutDuRejet($this->signe($this->corps(['type' => "charge.created\n"]))));
    }

    #[Test]
    public function sansStripeActifOuSansSecretLeWebhookEstRefuseEn404(): void
    {
        $requete = $this->signe($this->corps());

        self::assertSame(404, $this->statutDuRejet($requete, self::SECRET, 'fake'));
        self::assertSame(404, $this->statutDuRejet($requete, ''));
    }

    #[Test]
    public function leRemoteEventNeGardeQueLesChampsUtiles(): void
    {
        $evenement = $this->parseur()->parse($this->signe($this->corps()), self::SECRET);

        self::assertInstanceOf(RemoteEvent::class, $evenement);
        self::assertSame([
            'objet' => 'cs_test_a1',
            'payment_intent' => 'pi_test_1',
            'commande' => self::COMMANDE,
            'montant' => 1_650_000,
            'devise' => 'eur',
            'statut' => 'complete',
        ], $evenement->getPayload());

        $serialise = serialize($evenement);
        foreach (['cliente@example.com', 'Cliente Test', 'customer_details', 'BE', 'secret', 'unpaid'] as $interdit) {
            self::assertStringNotContainsString($interdit, $serialise, \sprintf('« %s » ne doit pas passer par Messenger.', $interdit));
        }
    }

    #[Test]
    public function unChampDeFormeInattendueEstAbandonneSansRejeterLEvenement(): void
    {
        $corps = $this->corps(['data' => ['object' => [
            'id' => 'cs_test_a1',
            'payment_intent' => ['id' => 'pi_x'],
            'amount_total' => '1650000',
            'currency' => 'EUR ; DROP',
            'status' => 'complete',
            'metadata' => ['commande' => 'pas-un-uuid'],
        ]]]);

        $evenement = $this->parseur()->parse($this->signe($corps), self::SECRET);

        self::assertInstanceOf(RemoteEvent::class, $evenement);
        self::assertSame(
            ['objet' => 'cs_test_a1', 'payment_intent' => null, 'commande' => null, 'montant' => null, 'devise' => null, 'statut' => 'complete'],
            $evenement->getPayload(),
            'Un montant en chaîne n\'est jamais converti : il est abandonné.',
        );
    }

    #[Test]
    public function unRemboursementEstMinimiseCommeLesAutres(): void
    {
        $corps = $this->corps(['type' => 'refund.failed', 'data' => ['object' => [
            'id' => 're_test_9', 'object' => 'refund', 'payment_intent' => 'pi_test_1', 'amount' => 1000, 'currency' => 'eur', 'status' => 'failed',
            'destination_details' => ['card' => ['reference' => 'x']],
        ]]]);

        $evenement = $this->parseur()->parse($this->signe($corps), self::SECRET);

        self::assertInstanceOf(RemoteEvent::class, $evenement);
        self::assertSame('refund.failed', $evenement->getName());
        self::assertSame('re_test_9', $evenement->getPayload()['objet']);
        self::assertSame(1000, $evenement->getPayload()['montant']);
        self::assertStringNotContainsString('destination_details', serialize($evenement));
    }
}
