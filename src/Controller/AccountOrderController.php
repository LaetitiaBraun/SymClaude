<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\HistoriqueCommandesQuery;
use App\Entity\Order;
use App\Entity\User;
use App\Payment\PaymentGatewayInterface;
use App\Repository\OrderRepository;
use App\Security\Voter\OrderVoter;
use Symfony\Bridge\Doctrine\Attribute\MapEntity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryString;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Historique et détail des commandes (réservé à ROLE_USER par `access_control` : `^/compte`).
 */
#[Route('/compte/commandes')]
final class AccountOrderController extends AbstractController
{
    private const PER_PAGE = 10;

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly PaymentGatewayInterface $paymentGateway,
    ) {
    }

    #[Route('', name: 'app_compte_commandes', methods: ['GET'])]
    public function liste(
        #[CurrentUser] User $user,
        #[MapQueryString] HistoriqueCommandesQuery $query = new HistoriqueCommandesQuery(),
    ): Response {
        $paginator = $this->orders->findForUserPaginated($user, $query->page, self::PER_PAGE);
        $pageCount = max(1, (int) ceil(\count($paginator) / self::PER_PAGE));

        if ($query->page > $pageCount) {
            throw new NotFoundHttpException('Page inexistante.');
        }

        return $this->render('account/commandes.html.twig', [
            'orders' => $paginator,
            'page' => $query->page,
            'pageCount' => $pageCount,
        ]);
    }

    #[Route('/{id}', name: 'app_compte_commande', requirements: ['id' => Requirement::UUID], methods: ['GET'])]
    #[IsGranted(OrderVoter::VIEW, subject: 'order', statusCode: Response::HTTP_NOT_FOUND)]
    public function detail(#[MapEntity] Order $order): Response
    {
        return $this->render('account/commande.html.twig', [
            'order' => $order,
            // Seulement si la commande est payable : le lien passe par la passerelle active.
            'paymentUrl' => $this->isGranted(OrderVoter::PAY, $order) ? $this->paymentGateway->startPayment($order) : null,
        ]);
    }
}
