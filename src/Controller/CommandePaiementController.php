<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PaiementCommandeData;
use App\Entity\Order;
use App\Enum\OrderStatus;
use App\Exception\PaiementIndisponibleException;
use App\Exception\QuotaDemoDepasseException;
use App\Security\Voter\OrderVoter;
use App\Service\DemarragePaiementService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Démarrage du paiement et pages de retour de la passerelle (ADR 0013 § 2 et § 5).
 * Réservé aux clientes pleinement authentifiées par `access_control` : `^/commande`.
 * Indépendant de la passerelle : l'adresse de paiement vient de `PaymentGatewayInterface`.
 */
final class CommandePaiementController extends AbstractController
{
    public function __construct(
        private readonly DemarragePaiementService $demarrage,
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Seul endroit (avec la validation de commande) où `startPayment()` est appelé : jamais sur un GET.
     */
    #[Route('/commande/{id}/payer', name: 'app_commande_payer', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function payer(#[MapEntity] Order $order, #[MapRequestPayload] PaiementCommandeData $data): Response
    {
        $id = $order->getId()->toRfc4122();

        if (!$this->isCsrfTokenValid(self::tokenId($order), $data->_token)) {
            $this->addFlash('error', $this->translator->trans('commande.flash.requete_invalide'));

            return $this->versLeDetail($id);
        }

        try {
            $url = $this->demarrage->demarrer($order);
        } catch (QuotaDemoDepasseException|PaiementIndisponibleException $e) {
            $this->addFlash('error', $e->affichable->trans($this->translator));

            return $this->versLeDetail($id);
        }

        return $this->redirect($url, Response::HTTP_SEE_OTHER);
    }

    /**
     * Retour de Stripe après le paiement (`success_url`). Affichage seul à ce lot : l'adresse ne prouve rien,
     * l'état affiché est celui de la commande. Routes actives seulement si `PAYMENT_GATEWAY=stripe`.
     */
    #[Route(
        '/commande/{id}/paiement-termine',
        name: 'app_commande_paiement_termine',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
        condition: "service('passerelle_stripe').estActive()",
    )]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function termine(#[MapEntity] Order $order): Response
    {
        $etat = match ($order->getStatus()) {
            OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Refunded => 'payee',
            OrderStatus::PendingPayment => 'en_attente',
            default => 'autre',
        };

        return $this->render('commande/paiement_termine.html.twig', ['order' => $order, 'etat' => $etat]);
    }

    /**
     * Retour de Stripe après abandon de la cliente (`cancel_url`) : message, aucune transition, retour au détail
     * d'où elle peut payer de nouveau ou annuler.
     */
    #[Route('/commande/{id}/paiement-interrompu', name: 'app_commande_paiement_interrompu', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function interrompu(#[MapEntity] Order $order): Response
    {
        $this->addFlash('info', $this->translator->trans('commande.flash.paiement_interrompu'));

        return $this->versLeDetail($order->getId()->toRfc4122());
    }

    /** Identifiant de jeton CSRF propre à la commande (utilisé aussi par le gabarit : `commande_payer_<uuid>`). */
    private static function tokenId(Order $order): string
    {
        return 'commande_payer_'.$order->getId()->toRfc4122();
    }

    private function versLeDetail(string $id): Response
    {
        return $this->redirectToRoute('app_compte_commande', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
