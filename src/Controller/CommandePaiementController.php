<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\PaiementCommandeData;
use App\Entity\Order;
use App\Exception\PaiementIndisponibleException;
use App\Exception\QuotaDemoDepasseException;
use App\Payment\Stripe\ReconciliationRetourStripe;
use App\Security\Voter\OrderVoter;
use App\Service\DemarragePaiementService;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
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
        private readonly ReconciliationRetourStripe $reconciliation,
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
     * Retour de Stripe après le paiement (`success_url`). L'adresse ne prouve rien : si la commande est encore en
     * attente, la session est relue par l'API et le même traitement idempotent que le webhook est appliqué
     * (ADR 0013 § 5, option B). Routes actives seulement si `PAYMENT_GATEWAY=stripe`.
     */
    #[Route(
        '/commande/{id}/paiement-termine',
        name: 'app_commande_paiement_termine',
        requirements: ['id' => Requirement::UUID],
        methods: ['GET'],
        condition: "service('passerelle_stripe').estActive()",
    )]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function termine(#[MapEntity] Order $order, Request $request): Response
    {
        // Lu sans validation de l'attribut : un `session_id` mal formé est ignoré, pas une erreur 404 (le format est vérifié par le service).
        $sessionId = $request->query->all()['session_id'] ?? null;
        $etat = $this->reconciliation->reconcilier($order, \is_string($sessionId) ? $sessionId : null);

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
