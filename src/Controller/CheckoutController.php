<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ValidationCommandeData;
use App\Entity\User;
use App\Exception\CommandeException;
use App\Exception\PaiementIndisponibleException;
use App\Payment\PaymentGatewayInterface;
use App\Service\CartService;
use App\Service\CheckoutService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Passage de commande (réservé aux clientes pleinement authentifiées par `access_control` : `^/commande`).
 */
final class CheckoutController extends AbstractController
{
    public function __construct(
        private readonly CartService $cart,
        private readonly CheckoutService $checkout,
        private readonly PaymentGatewayInterface $paymentGateway,
        private readonly TranslatorInterface $translator,
    ) {
    }

    #[Route('/commande', name: 'app_commande', methods: ['GET'])]
    public function recapitulatif(#[CurrentUser] User $user): Response
    {
        $lines = $this->cart->getLines();
        if ([] === $lines) {
            $this->addFlash('info', $this->translator->trans('commande.erreur.panier_vide'));

            return $this->redirectToRoute('app_panier', status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('commande/recapitulatif.html.twig', [
            'user' => $user,
            'lines' => $lines,
            'totalInCents' => $this->cart->getTotalInCents(),
            'empreinte' => $this->cart->getEmpreinte(),
        ]);
    }

    #[Route('/commande/valider', name: 'app_commande_valider', methods: ['POST'])]
    public function valider(#[CurrentUser] User $user, #[MapRequestPayload] ValidationCommandeData $data): Response
    {
        if (!$this->isCsrfTokenValid('commande_valider', $data->_token)) {
            $this->addFlash('error', $this->translator->trans('commande.flash.requete_invalide'));

            return $this->redirectToRoute('app_commande', status: Response::HTTP_SEE_OTHER);
        }

        // Double soumission : le panier est déjà vidé, la commande existe.
        if (0 === $this->cart->getItemCount()) {
            $this->addFlash('info', $this->translator->trans('commande.flash.deja_enregistree'));

            return $this->redirectToRoute('app_compte_commandes', status: Response::HTTP_SEE_OTHER);
        }

        try {
            $order = $this->checkout->passerCommande($user, $data->empreinte);
        } catch (CommandeException $e) {
            $this->addFlash('error', $e->affichable->trans($this->translator));

            return $this->redirectToRoute('app_commande', status: Response::HTTP_SEE_OTHER);
        }

        $this->addFlash('success', $this->translator->trans('commande.flash.enregistree'));

        // L'identifiant est lu avant tout appel à la passerelle.
        $id = $order->getId()->toRfc4122();

        try {
            return $this->redirect($this->paymentGateway->startPayment($order), Response::HTTP_SEE_OTHER);
        } catch (PaiementIndisponibleException $e) {
            // La commande existe : la cliente réessaie depuis le détail (bouton « Payer »).
            $this->addFlash('error', $e->affichable->trans($this->translator));

            return $this->redirectToRoute('app_compte_commande', ['id' => $id], Response::HTTP_SEE_OTHER);
        }
    }
}
