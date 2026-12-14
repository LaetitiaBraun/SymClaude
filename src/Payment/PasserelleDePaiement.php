<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use App\Payment\Stripe\StripePaymentGateway;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Passerelle composite (ADR 0013 § 6) : seule implémentation connue des contrôleurs.
 *
 * - `startPayment()` délègue à la passerelle active (`PAYMENT_GATEWAY`) et valide l'URL renvoyée contre une liste
 *   blanche, pour toute passerelle (point B4 : pas de redirection ouverte) ;
 * - `refund()` délègue à la passerelle qui a encaissé la commande (`Order::getPaymentGateway()`, nulle = simulée) :
 *   une commande payée en simulation reste remboursée en simulation après une bascule vers Stripe.
 */
#[AsAlias(PaymentGatewayInterface::class)]
final class PasserelleDePaiement implements PaymentGatewayInterface
{
    /**
     * @param ContainerInterface $passerelles    passerelles indexées par la valeur de {@see Passerelle}
     * @param list<string>       $hotesAutorises hôtes `https` vers lesquels une passerelle peut rediriger
     */
    public function __construct(
        #[AutowireLocator([
            'fake' => FakePaymentGateway::class,
            'stripe' => StripePaymentGateway::class,
        ])]
        private readonly ContainerInterface $passerelles,
        #[Autowire(env: 'enum:App\Payment\Passerelle:PAYMENT_GATEWAY')]
        private readonly Passerelle $active,
        #[Autowire('%app.paiement.hotes_autorises%')]
        private readonly array $hotesAutorises,
    ) {
    }

    public function startPayment(Order $order): string
    {
        $url = $this->passerelle($this->active)->startPayment($order);

        if (!$this->estRedirectionAutorisee($url)) {
            // Message sans l'URL : elle peut contenir un identifiant de session.
            throw new \LogicException('La passerelle de paiement a renvoyé une adresse de redirection non autorisée.');
        }

        return $url;
    }

    public function refund(Order $order): Remboursement
    {
        return $this->passerelle($order->getPaymentGateway() ?? Passerelle::Simulee)->refund($order);
    }

    /**
     * Liste blanche des redirections (B4) : chemin relatif de ce site (un seul `/` initial, sans `\` ni caractère
     * de contrôle), ou URL `https` sans identifiants dont l'hôte, comparé exactement, figure dans la liste.
     */
    public function estRedirectionAutorisee(string $url): bool
    {
        if ('' === $url || 1 === preg_match('/[\x00-\x20\x7f\\\\]/', $url)) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }

        $parties = parse_url($url);
        if (false === $parties || 'https' !== ($parties['scheme'] ?? null)) {
            return false;
        }
        if (isset($parties['user']) || isset($parties['pass']) || (isset($parties['port']) && 443 !== $parties['port'])) {
            return false;
        }

        return \in_array(strtolower($parties['host'] ?? ''), $this->hotesAutorises, true);
    }

    private function passerelle(Passerelle $passerelle): PaymentGatewayInterface
    {
        $service = $this->passerelles->get($passerelle->value);
        \assert($service instanceof PaymentGatewayInterface);

        return $service;
    }
}
