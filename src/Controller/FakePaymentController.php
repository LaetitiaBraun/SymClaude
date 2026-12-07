<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ActionPaiementData;
use App\Entity\Order;
use App\Enum\PaymentOutcome;
use App\Security\Voter\OrderVoter;
use App\Service\OrderPaymentService;
use App\Service\QuotaDemoService;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Passerelle bancaire simulée (CLAUDE.md §4.4). Aucun paiement réel.
 *
 * La page exige ORDER_PAY (propriétaire et commande en attente de paiement). Les trois actions
 * n'exigent que ORDER_VIEW : un double clic (commande déjà payée) doit aboutir à un message neutre,
 * pas à une 404 ; l'état réel est arbitré par OrderTransitioner sous verrou.
 * Réservé aux clientes pleinement authentifiées par `access_control` : `^/paiement` (GET compris,
 * pour que la cible soit mémorisée avant la reconnexion). Les routes n'existent que si
 * `PAYMENT_GATEWAY=fake` (condition `passerelle_simulee`, 404 sinon).
 */
#[Route('/paiement/{id}', requirements: ['id' => Requirement::UUID], condition: "service('passerelle_simulee').estActive()")]
final class FakePaymentController extends AbstractController
{
    public function __construct(
        private readonly OrderPaymentService $payment,
        private readonly OrderTransitioner $transitioner,
        private readonly QuotaDemoService $quota,
    ) {
    }

    #[Route('', name: 'app_paiement', methods: ['GET'])]
    #[IsGranted(OrderVoter::PAY, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function page(#[MapEntity] Order $order): Response
    {
        return $this->render('paiement/page.html.twig', ['order' => $order]);
    }

    #[Route('/succes', name: 'app_paiement_succes', methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function succes(#[MapEntity] Order $order, #[MapRequestPayload] ActionPaiementData $data): Response
    {
        if (!$this->isCsrfTokenValid($this->tokenId('succes', $order), $data->_token)) {
            return $this->jetonInvalide($order);
        }

        // L'identifiant est lu avant : en cas de stock insuffisant, l'EntityManager est réinitialisé.
        $id = $order->getId()->toRfc4122();

        switch ($this->payment->payer($order)) {
            case PaymentOutcome::Paid:
                $this->addFlash('success', 'Paiement accepté. Vous allez recevoir un email de confirmation.');
                break;
            case PaymentOutcome::AlreadyProcessed:
                $this->addFlash('info', 'Cette commande a déjà été traitée.');
                break;
            case PaymentOutcome::OutOfStock:
                $this->addFlash('error', 'Un article de votre commande n’est plus disponible en quantité suffisante : le paiement n’a pas été effectué et la commande est annulée.');
                break;
            case PaymentOutcome::QuotaExceeded:
                $this->addFlash('error', 'Site de démonstration : '.$this->quota->getQuota().' exemplaire(s) au plus par période de 24 heures. Le paiement n’a pas été effectué ; la commande reste en attente.');
                break;
        }

        return $this->redirectToRoute('app_compte_commande', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/echec', name: 'app_paiement_echec', methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function echec(#[MapEntity] Order $order, #[MapRequestPayload] ActionPaiementData $data): Response
    {
        if (!$this->isCsrfTokenValid($this->tokenId('echec', $order), $data->_token)) {
            return $this->jetonInvalide($order);
        }

        // Aucune transition : la commande reste en attente, la cliente peut réessayer.
        // Le « checkout » du §4.4 est ici la page de paiement de la commande : le panier est
        // déjà vidé, donc /commande renverrait vers /panier.
        if (!$this->isGranted(OrderVoter::PAY, $order)) {
            $this->addFlash('info', 'Cette commande a déjà été traitée.');

            return $this->versLeDetail($order);
        }

        $this->addFlash('error', 'Paiement refusé : fonds insuffisants. Vous pouvez réessayer.');

        return $this->redirectToRoute('app_paiement', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
    }

    #[Route('/abandon', name: 'app_paiement_abandon', methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function abandon(#[MapEntity] Order $order, #[MapRequestPayload] ActionPaiementData $data): Response
    {
        if (!$this->isCsrfTokenValid($this->tokenId('abandon', $order), $data->_token)) {
            return $this->jetonInvalide($order);
        }

        if ($this->transitioner->appliquer($order, OrderTransition::CANCEL)) {
            $this->addFlash('info', 'Paiement abandonné : la commande est annulée.');
        } else {
            $this->addFlash('info', 'Cette commande a déjà été traitée.');
        }

        return $this->versLeDetail($order);
    }

    /**
     * Identifiant de jeton CSRF propre à l'action et à la commande (utilisé aussi par le template).
     */
    private function tokenId(string $action, Order $order): string
    {
        return \sprintf('paiement_%s_%s', $action, $order->getId()->toRfc4122());
    }

    private function jetonInvalide(Order $order): Response
    {
        $this->addFlash('error', 'Requête invalide, veuillez réessayer.');

        return $this->isGranted(OrderVoter::PAY, $order)
            ? $this->redirectToRoute('app_paiement', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER)
            : $this->versLeDetail($order);
    }

    private function versLeDetail(Order $order): Response
    {
        return $this->redirectToRoute('app_compte_commande', ['id' => $order->getId()->toRfc4122()], Response::HTTP_SEE_OTHER);
    }
}
