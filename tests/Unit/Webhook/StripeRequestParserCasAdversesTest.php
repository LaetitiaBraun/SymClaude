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
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\RemoteEvent\Messenger\ConsumeRemoteEventMessage;
use Symfony\Component\RemoteEvent\RemoteEvent;
use Symfony\Component\Webhook\Exception\RejectWebhookException;

/**
 * Cas adverses du parseur de webhooks Stripe (ADR 0013 § 4 et § 13) qui complètent `StripeRequestParserTest` :
 * corps réencodé, en-têtes tordus, charges utiles de type inattendu, contenu des messages Messenger.
 */
#[CoversClass(StripeRequestParser::class)]
final class StripeRequestParserCasAdversesTest extends TestCase
{
    private const SECRET = 'whsec_test_factice';
    private const COMMANDE = '0198a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';
    private const MAINTENANT = 1_800_000_000;

    private function parseur(): StripeRequestParser
    {
        return new StripeRequestParser(new MockClock('@'.self::MAINTENANT), new PasserelleStripe('stripe'));
    }

    /**
     * @return array<string, mixed>
     */
    private function evenement(): array
    {
        return [
            'id' => 'evt_test_1',
            'type' => 'checkout.session.completed',
            'livemode' => false,
            'data' => ['object' => [
                'id' => 'cs_test_a1',
                'payment_intent' => 'pi_test_1',
                'amount_total' => 1_650_000,
                'currency' => 'eur',
                'status' => 'complete',
                'metadata' => ['commande' => self::COMMANDE],
                'customer_details' => ['email' => 'cliente@example.com'],
            ]],
        ];
    }

    /**
     * @param array<string, mixed> $objet champs de `data.object` à remplacer
     */
    private function corpsAvecObjet(array $objet): string
    {
        $evenement = $this->evenement();
        $evenement['data']['object'] = array_replace($evenement['data']['object'], $objet);

        return json_encode($evenement, \JSON_THROW_ON_ERROR | \JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function signature(string $corps, int $t): string
    {
        return hash_hmac('sha256', $t.'.'.$corps, self::SECRET);
    }

    private function requete(string $corps, ?string $entete): Request
    {
        $serveur = ['CONTENT_TYPE' => 'application/json'];
        if (null !== $entete) {
            $serveur['HTTP_STRIPE_SIGNATURE'] = $entete;
        }

        return Request::create('/webhook/stripe', 'POST', [], [], [], $serveur, $corps);
    }

    private function signe(string $corps): Request
    {
        return $this->requete($corps, \sprintf('t=%d,v1=%s', self::MAINTENANT, self::signature($corps, self::MAINTENANT)));
    }

    private function statutDuRejet(Request $requete): int
    {
        try {
            $this->parseur()->parse($requete, self::SECRET);
        } catch (RejectWebhookException $e) {
            return $e->getStatusCode();
        }

        self::fail('Le webhook aurait dû être rejeté.');
    }

    /**
     * @return array<string, mixed>
     */
    private function charge(string $corps): array
    {
        $evenement = $this->parseur()->parse($this->signe($corps), self::SECRET);
        self::assertInstanceOf(RemoteEvent::class, $evenement);

        return $evenement->getPayload();
    }

    /**
     * @return iterable<string, array{callable(string): string}>
     */
    public static function reencodages(): iterable
    {
        yield 'indenté' => [static fn (string $corps): string => json_encode(json_decode($corps, true), \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR)];
        yield 'espaces après les deux-points' => [static fn (string $corps): string => str_replace('":', '": ', $corps)];
        yield 'retour à la ligne final' => [static fn (string $corps): string => $corps."\n"];
        yield 'barres obliques échappées' => [static fn (string $corps): string => str_replace('checkout.session.completed', 'checkout\/session.completed', $corps)];
        yield 'clés dans un autre ordre' => [static function (string $corps): string {
            $donnees = json_decode($corps, true);

            return json_encode(array_reverse($donnees, true), \JSON_THROW_ON_ERROR);
        }];
        yield 'octets de nomenclature en tête' => [static fn (string $corps): string => "\xEF\xBB\xBF".$corps];
    }

    /**
     * @param callable(string): string $transformer
     */
    #[Test]
    #[DataProvider('reencodages')]
    public function uneSignatureCalculeeSurLeCorpsOriginalNeValidePasUnCorpsRedecodeEtReencode(callable $transformer): void
    {
        $original = $this->corpsAvecObjet([]);
        $reencode = $transformer($original);
        self::assertNotSame($original, $reencode);

        // Signature de l'original, corps réencodé : les octets bruts comptent, pas leur sens JSON.
        $requete = $this->requete($reencode, \sprintf('t=%d,v1=%s', self::MAINTENANT, self::signature($original, self::MAINTENANT)));

        self::assertSame(406, $this->statutDuRejet($requete));
    }

    #[Test]
    public function uneSignatureCalculeeSurLeCorpsEnvoyeResteValideMemeIndente(): void
    {
        $indente = json_encode($this->evenement(), \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR);

        self::assertSame('evt_test_1', $this->parseur()->parse($this->signe($indente), self::SECRET)?->getId());
    }

    #[Test]
    public function uneSignatureCalculeeAvecUnAutreHorodatageQueCelDeLEnteteEstRejetee(): void
    {
        $corps = $this->corpsAvecObjet([]);
        $requete = $this->requete($corps, \sprintf('t=%d,v1=%s', self::MAINTENANT, self::signature($corps, self::MAINTENANT - 1)));

        self::assertSame(406, $this->statutDuRejet($requete));
    }

    #[Test]
    public function uneSignatureQuiNeCouvreQueLeCorpsSansHorodatageEstRejetee(): void
    {
        $corps = $this->corpsAvecObjet([]);
        $requete = $this->requete($corps, \sprintf('t=%d,v1=%s', self::MAINTENANT, hash_hmac('sha256', $corps, self::SECRET)));

        self::assertSame(406, $this->statutDuRejet($requete));
    }

    #[Test]
    public function unCorpsVideEstRejeteSigneOuNon(): void
    {
        self::assertSame(406, $this->statutDuRejet($this->requete('', null)));
        self::assertSame(406, $this->statutDuRejet($this->signe('')), 'Signé mais vide : ce n\'est pas du JSON.');
        self::assertSame(406, $this->statutDuRejet($this->signe('null')));
        self::assertSame(406, $this->statutDuRejet($this->signe('[]')));
        self::assertSame(406, $this->statutDuRejet($this->signe('{')));
    }

    #[Test]
    public function plusieursHorodatagesSeulLeDernierCompteEtIlEstVerifie(): void
    {
        $corps = $this->corpsAvecObjet([]);
        $bonne = self::signature($corps, self::MAINTENANT);

        // Le dernier `t` est celui qui sert au calcul : un premier `t` hors tolérance ne rend rien valide, et inversement.
        self::assertInstanceOf(
            RemoteEvent::class,
            $this->parseur()->parse($this->requete($corps, \sprintf('t=1,t=%d,v1=%s', self::MAINTENANT, $bonne)), self::SECRET),
        );
        self::assertSame(406, $this->statutDuRejet($this->requete($corps, \sprintf('t=%d,t=1,v1=%s', self::MAINTENANT, $bonne))), 'Le dernier `t` (1) est hors tolérance et ne correspond pas à la signature.');
        self::assertSame(406, $this->statutDuRejet($this->requete($corps, \sprintf('t=%d,t=%d,v1=%s', self::MAINTENANT, self::MAINTENANT + 1, $bonne))));
    }

    #[Test]
    public function unRejeuAvecUnVieilHorodatageSigneEstRejeteMemeSiUnTRecentEstAjoutePourLaToleranceSeule(): void
    {
        $corps = $this->corpsAvecObjet([]);
        $vieux = self::MAINTENANT - 3600;
        // La signature valable est celle du vieux `t` ; on ajoute un `t` récent pour tromper la tolérance : le calcul change, rejet.
        $requete = $this->requete($corps, \sprintf('t=%d,t=%d,v1=%s', $vieux, self::MAINTENANT, self::signature($corps, $vieux)));

        self::assertSame(406, $this->statutDuRejet($requete));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function entetesDeSchemaInconnu(): iterable
    {
        $bon = str_repeat('a', 64);
        yield 'v2 seul' => ['t='.self::MAINTENANT.',v2='.$bon];
        yield 'v0 et v2' => ['t='.self::MAINTENANT.',v0='.$bon.',v2='.$bon];
        yield 'V1 en majuscules (nom de schéma)' => ['t='.self::MAINTENANT.',V1='.$bon];
        yield 'T en majuscule' => ['T='.self::MAINTENANT.',v1='.$bon];
        yield 'signature sur plusieurs lignes' => ['t='.self::MAINTENANT."\nv1=".$bon];
        yield 'horodatage négatif' => ['t=-5,v1='.$bon];
        yield 'horodatage décimal' => ['t=1800000000.5,v1='.$bon];
        yield 'horodatage de 13 chiffres (millisecondes)' => ['t=1800000000000,v1='.$bon];
        yield 'horodatage avec plus' => ['t=+1800000000,v1='.$bon];
    }

    #[Test]
    #[DataProvider('entetesDeSchemaInconnu')]
    public function unSchemaDeSignatureInconnuOuUnHorodatageTordusSontRejetes(string $entete): void
    {
        self::assertSame(406, $this->statutDuRejet($this->requete($this->corpsAvecObjet([]), $entete)));
    }

    #[Test]
    public function uneSignatureValideEnMajusculesHexadecimalesEstRefuseeFormatStrict(): void
    {
        $corps = $this->corpsAvecObjet([]);
        $requete = $this->requete($corps, \sprintf('t=%d,v1=%s', self::MAINTENANT, strtoupper(self::signature($corps, self::MAINTENANT))));

        self::assertSame(406, $this->statutDuRejet($requete));
    }

    #[Test]
    public function desEspacesAutourDesElementsDeLEnteteSontToleres(): void
    {
        $corps = $this->corpsAvecObjet([]);
        $requete = $this->requete($corps, \sprintf('t=%d, v1=%s', self::MAINTENANT, self::signature($corps, self::MAINTENANT)));

        self::assertInstanceOf(RemoteEvent::class, $this->parseur()->parse($requete, self::SECRET));
    }

    #[Test]
    public function livemodeNulOuNumeriqueOuTableauEstRejete(): void
    {
        foreach ([null, 0, 1, '', 'true', [], [false]] as $valeur) {
            $evenement = $this->evenement();
            $evenement['livemode'] = $valeur;

            self::assertSame(406, $this->statutDuRejet($this->signe(json_encode($evenement, \JSON_THROW_ON_ERROR))), 'livemode = '.json_encode($valeur));
        }
    }

    #[Test]
    public function unMontantEnFlottantOuEnChaineOuNegatifEstAbandonneOuGardeSelonSonType(): void
    {
        self::assertNull($this->charge($this->corpsAvecObjet(['amount_total' => 1_650_000.0]))['montant'], 'Un flottant (même entier) n\'est jamais accepté.');
        self::assertNull($this->charge($this->corpsAvecObjet(['amount_total' => '1650000']))['montant']);
        self::assertNull($this->charge($this->corpsAvecObjet(['amount_total' => 1650000.5]))['montant']);
        self::assertNull($this->charge($this->corpsAvecObjet(['amount_total' => true]))['montant']);
        self::assertNull($this->charge($this->corpsAvecObjet(['amount_total' => null]))['montant']);
        self::assertNull($this->charge($this->corpsAvecObjet(['amount_total' => [1]]))['montant']);
        self::assertSame(1_650_000, $this->charge($this->corpsAvecObjet([]))['montant']);
    }

    #[Test]
    public function uneDeviseEnMajusculesOuAvecDesEspacesEstAbandonnee(): void
    {
        foreach (['EUR', 'Eur', ' eur', 'eur ', 'euro', 'eu'] as $devise) {
            self::assertNull($this->charge($this->corpsAvecObjet(['currency' => $devise]))['devise'], \sprintf('Devise « %s ».', $devise));
        }
        self::assertSame('eur', $this->charge($this->corpsAvecObjet(['currency' => 'eur']))['devise']);
    }

    #[Test]
    public function uneMetadonneeAbsenteOuInvalideDonneUneCommandeNulle(): void
    {
        $evenement = $this->evenement();
        unset($evenement['data']['object']['metadata']);
        self::assertNull($this->charge(json_encode($evenement, \JSON_THROW_ON_ERROR))['commande']);

        foreach ([[], ['commande' => null], ['commande' => 12], ['commande' => ['x']], ['commande' => ''], ['commande' => strtoupper(self::COMMANDE)], 'texte'] as $metadonnees) {
            self::assertNull($this->charge($this->corpsAvecObjet(['metadata' => $metadonnees]))['commande'], json_encode($metadonnees));
        }
    }

    #[Test]
    public function unIdentifiantDObjetOuDePaymentIntentDeMauvaiseFormeEstAbandonne(): void
    {
        $charge = $this->charge($this->corpsAvecObjet(['id' => 'sub_123', 'payment_intent' => 'cs_test_1']));
        self::assertNull($charge['objet']);
        self::assertNull($charge['payment_intent']);

        $charge = $this->charge($this->corpsAvecObjet(['id' => 'cs_test_a1/../x', 'payment_intent' => 'pi_test_1/x']));
        self::assertNull($charge['objet']);
        self::assertNull($charge['payment_intent']);
    }

    /**
     * RÉGRESSION ATTENDUE (rouge tant que le code de production n'est pas corrigé) : en PCRE, `$` accepte un saut de
     * ligne final, donc `/^…[a-z]{3}$/` laisse passer « eur\n ». Les formats de `StripeRequestParser::minimiser()`
     * doivent se terminer par `\z` (ou porter le modificateur `D`).
     */
    #[Test]
    public function unIdentifiantAvecUnSautDeLigneFinalEstAbandonne(): void
    {
        $charge = $this->charge($this->corpsAvecObjet([
            'id' => "cs_test_a1\n",
            'payment_intent' => "pi_test_1\n",
            'currency' => "eur\n",
            'status' => "complete\n",
            'metadata' => ['commande' => self::COMMANDE."\n"],
        ]));

        self::assertSame(['objet' => null, 'payment_intent' => null, 'commande' => null, 'devise' => null, 'statut' => null], array_diff_key($charge, ['montant' => 1]));
    }

    #[Test]
    public function unObjetDeDonneesVideEstAccepteAvecUneChargeToutNulle(): void
    {
        $evenement = $this->evenement();
        $evenement['data']['object'] = [];

        $charge = $this->charge(json_encode($evenement, \JSON_THROW_ON_ERROR));

        self::assertSame(['objet' => null, 'payment_intent' => null, 'commande' => null, 'montant' => null, 'devise' => null, 'statut' => null], $charge);
    }

    #[Test]
    public function leMessageMessengerSerialiseNeContientAucuneDonneeDeLaCliente(): void
    {
        $corps = $this->corpsAvecObjet([
            'customer_email' => 'cliente@example.com',
            'customer_details' => ['email' => 'cliente@example.com', 'name' => 'Cliente Test', 'phone' => '+3249999999', 'address' => ['line1' => '1 rue du Piano', 'country' => 'BE']],
            'shipping_details' => ['name' => 'Cliente Test', 'address' => ['line1' => '1 rue du Piano']],
            'payment_method_details' => ['card' => ['last4' => '4242']],
        ]);
        $evenement = $this->parseur()->parse($this->signe($corps), self::SECRET);
        self::assertInstanceOf(RemoteEvent::class, $evenement);

        $encode = (new PhpSerializer())->encode(new Envelope(new ConsumeRemoteEventMessage('stripe', $evenement)));
        $contenu = $encode['body'];

        foreach (['cliente@example.com', 'Cliente Test', '+3249999999', 'rue du Piano', '4242', 'customer', 'shipping', 'BE'] as $interdit) {
            self::assertStringNotContainsString($interdit, $contenu, \sprintf('« %s » ne doit pas figurer dans messenger_messages.', $interdit));
        }
        self::assertStringContainsString('evt_test_1', $contenu);
        self::assertStringContainsString(self::COMMANDE, $contenu);
    }
}
