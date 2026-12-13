<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\AnnulationCommandeData;
use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Security\Voter\OrderVoter;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Annulation par la cliente d'une commande en attente de paiement (ADR 0012 § 5).
 * Réservé aux clientes pleinement authentifiées par `access_control` : `^/commande`.
 * Motif `cliente` : aucun email. Indépendant de la passerelle de paiement.
 */
final class OrderCancelController extends AbstractController
{
    public function __construct(
        private readonly OrderTransitioner $transitioner,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/commande/{id}/annuler', name: 'app_commande_annuler', requirements: ['id' => Requirement::UUID], methods: ['POST'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function annuler(#[MapEntity] Order $order, #[MapRequestPayload] AnnulationCommandeData $data): Response
    {
        // Lu avant : l'EntityManager peut être réinitialisé par la transaction.
        $id = $order->getId()->toRfc4122();

        if (!$this->isCsrfTokenValid(self::tokenId($order), $data->_token)) {
            $this->addFlash('error', $this->translator->trans('commande.flash.requete_invalide'));

            return $this->versLeDetail($id);
        }

        if (!$this->isGranted(OrderVoter::CANCEL, $order)) {
            // Double envoi : déjà annulée par la cliente, message neutre. Tout autre état (payée, expédiée…) : refus.
            if (OrderStatus::Cancelled === $order->getStatus() && MotifAnnulation::Cliente === $order->getCancellationReason()) {
                $this->addFlash('info', $this->translator->trans('commande.flash.deja_traitee'));

                return $this->versLeDetail($id);
            }

            throw $this->createNotFoundException();
        }

        if ($this->transitioner->appliquer($order, OrderTransition::CANCEL, [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Cliente])) {
            $this->addFlash('success', $this->translator->trans('commande.flash.annulee'));
        } else {
            $this->addFlash('info', $this->translator->trans('commande.flash.deja_traitee'));
        }

        return $this->versLeDetail($id);
    }

    /** Identifiant de jeton CSRF propre à la commande (utilisé aussi par le gabarit : `commande_annuler_<uuid>`). */
    private static function tokenId(Order $order): string
    {
        return 'commande_annuler_'.$order->getId()->toRfc4122();
    }

    private function versLeDetail(string $id): Response
    {
        return $this->redirectToRoute('app_compte_commande', ['id' => $id], Response::HTTP_SEE_OTHER);
    }
}
