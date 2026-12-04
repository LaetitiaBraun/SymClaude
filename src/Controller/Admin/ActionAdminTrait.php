<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Uid\Uuid;

/**
 * Éléments communs aux actions sensibles du back-office (ADR 0007, § 2) : page de confirmation,
 * refus de jeton et redirection 303 vers la page de détail. Aucune logique métier.
 *
 * Jeton invalide ou absent : aucune modification, message d'erreur et redirection vers le détail
 * (la page de confirmation peut être rechargée, un 403 ferait perdre le contexte à l'administratrice).
 */
trait ActionAdminTrait
{
    /**
     * @param list<string> $details
     */
    private function pageConfirmation(string $titre, string $texte, array $details, string $tokenId, string $libelleBouton, string $urlAnnulation, bool $destructive = false): Response
    {
        return $this->render('admin/confirmation.html.twig', [
            'titre' => $titre,
            'texte' => $texte,
            'details' => $details,
            'token_id' => $tokenId,
            'libelle_bouton' => $libelleBouton,
            'url_annulation' => $urlAnnulation,
            'destructive' => $destructive,
            'formulaire' => null,
        ]);
    }

    private function jetonValide(string $tokenId, ?string $jeton): bool
    {
        return null !== $jeton && '' !== $jeton && $this->isCsrfTokenValid($tokenId, $jeton);
    }

    private function refuserJeton(string $urlDetail): RedirectResponse
    {
        $this->addFlash('danger', 'Jeton de sécurité invalide ou expiré : aucune modification n\'a été effectuée. Recommencez.');

        return $this->redirect($urlDetail, Response::HTTP_SEE_OTHER);
    }

    private function urlDetail(AdminUrlGeneratorInterface $urls, string $controller, Uuid $id): string
    {
        return $urls->unsetAll()
            ->setController($controller)
            ->setAction(Action::DETAIL)
            ->setEntityId($id->toRfc4122())
            ->generateUrl();
    }
}
