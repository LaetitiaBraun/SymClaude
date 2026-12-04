<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\ActionAdminData;
use App\Entity\User;
use App\Repository\OrderRepository;
use App\Service\Admin\AdministrationComptes;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\ArrayField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\EmailField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Comptes (ADR 0007, § 6) : aucun formulaire, aucun mot de passe ni email modifiable ici.
 * Trois actions : accorder ou retirer le rôle administrateur, marquer l'email comme vérifié.
 *
 * @extends AbstractCrudController<User>
 */
#[AdminRoute(path: 'comptes', name: 'compte', options: ['requirements' => ['entityId' => Requirement::UUID]])]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class UserCrudController extends AbstractCrudController
{
    use ActionAdminTrait;

    public function __construct(
        private readonly AdministrationComptes $comptes,
        private readonly OrderRepository $commandes,
        private readonly AdminUrlGeneratorInterface $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return User::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('compte')
            ->setEntityLabelInPlural('comptes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['email'])
            ->setPaginatorPageSize(30)
            ->setDateTimeFormat(DateTimeField::FORMAT_SHORT, DateTimeField::FORMAT_SHORT);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);

        $accorder = Action::new('accorderAdmin', 'Accorder le rôle administrateur', 'fa fa-user-shield')
            ->linkToCrudAction('accorderAdmin')
            ->displayIf(static fn (User $u): bool => $u->isVerified() && !$u->isAdministrateur())
            ->addCssClass('btn btn-primary');
        $retirer = Action::new('retirerAdmin', 'Retirer le rôle administrateur', 'fa fa-user-minus')
            ->linkToCrudAction('retirerAdmin')
            ->displayIf(fn (User $u): bool => $u->isAdministrateur() && !$this->estMoi($u))
            ->addCssClass('btn btn-warning');
        $verifier = Action::new('marquerVerifie', 'Marquer l\'email comme vérifié', 'fa fa-envelope-circle-check')
            ->linkToCrudAction('marquerVerifie')
            ->displayIf(static fn (User $u): bool => !$u->isVerified())
            ->addCssClass('btn btn-secondary');

        foreach ([$accorder, $retirer, $verifier] as $action) {
            $actions->add(Crud::PAGE_DETAIL, $action)->add(Crud::PAGE_INDEX, $action);
        }

        return $actions;
    }

    public function configureFields(string $pageName): iterable
    {
        yield EmailField::new('email', 'Email');

        // Lecture via les méthodes métier de User (isAdministrateur(), isVerified()).
        yield BooleanField::new('administrateur', 'Administrateur')
            ->renderAsSwitch(false);

        yield BooleanField::new('verified', 'Email vérifié')
            ->renderAsSwitch(false);

        yield DateTimeField::new('createdAt', 'Inscrit le');

        // Le nombre de commandes vient d'une méthode de repository (ADR 0007, § 6). Un champ virtuel
        // serait « inaccessible » : on s'appuie sur la propriété `id` et on remplace l'affichage.
        yield TextField::new('id', 'Commandes')
            ->formatValue(fn (mixed $valeur, User $u): string => (string) $this->commandes->countForUser($u))
            ->onlyOnDetail();

        yield ArrayField::new('roles', 'Rôles stockés')
            ->onlyOnDetail();
    }

    /**
     * @param AdminContext<User> $context
     */
    #[AdminRoute(path: '/{entityId}/accorder-admin', name: 'accorder_admin', options: ['methods' => ['GET', 'POST']])]
    public function accorderAdmin(AdminContext $context, #[MapRequestPayload(acceptFormat: 'form')] ?ActionAdminData $data = null): Response
    {
        return $this->traiter($context, $data, 'accorder', 'Accorder le rôle administrateur', 'Ce compte pourra accéder au back-office. Seul un compte à l\'email vérifié peut l\'obtenir.', 'Confirmer');
    }

    /**
     * @param AdminContext<User> $context
     */
    #[AdminRoute(path: '/{entityId}/retirer-admin', name: 'retirer_admin', options: ['methods' => ['GET', 'POST']])]
    public function retirerAdmin(AdminContext $context, #[MapRequestPayload(acceptFormat: 'form')] ?ActionAdminData $data = null): Response
    {
        return $this->traiter($context, $data, 'retirer', 'Retirer le rôle administrateur', 'Ce compte perdra l\'accès au back-office dès sa prochaine requête.', 'Confirmer le retrait', true);
    }

    /**
     * @param AdminContext<User> $context
     */
    #[AdminRoute(path: '/{entityId}/marquer-verifie', name: 'marquer_verifie', options: ['methods' => ['GET', 'POST']])]
    public function marquerVerifie(AdminContext $context, #[MapRequestPayload(acceptFormat: 'form')] ?ActionAdminData $data = null): Response
    {
        return $this->traiter($context, $data, 'verifier', 'Marquer l\'email comme vérifié', 'L\'email sera considéré comme vérifié. Cette action est à sens unique.', 'Confirmer');
    }

    /**
     * GET : confirmation. POST : jeton `admin_compte_<action>_<uuid>` vérifié, puis AdministrationComptes ;
     * le message du résultat est affiché tel quel. Redirection 303 vers le détail.
     *
     * @param AdminContext<User> $context
     */
    private function traiter(AdminContext $context, ?ActionAdminData $data, string $action, string $titre, string $texte, string $libelleBouton, bool $destructive = false): Response
    {
        $cible = $context->getEntity()->getInstance();
        \assert($cible instanceof User);

        $id = $cible->getId();
        $urlDetail = $this->urlDetail($this->urls, self::class, $id);
        $tokenId = \sprintf('admin_compte_%s_%s', $action, $id->toRfc4122());

        if (!$context->getRequest()->isMethod('POST')) {
            return $this->pageConfirmation($titre, \sprintf('%s — %s', $cible->getEmail(), $texte), [], $tokenId, $libelleBouton, $urlDetail, $destructive);
        }

        if (!$this->jetonValide($tokenId, $data?->_token)) {
            return $this->refuserJeton($urlDetail);
        }

        $administrateur = $this->getUser();
        \assert($administrateur instanceof User);

        $resultat = match ($action) {
            'accorder' => $this->comptes->accorderRoleAdministrateur($administrateur, $cible),
            'retirer' => $this->comptes->retirerRoleAdministrateur($administrateur, $cible),
            default => $this->comptes->marquerEmailVerifie($administrateur, $cible),
        };

        $this->addFlash($resultat->estUnSucces() ? 'success' : 'danger', $resultat->message());

        return $this->redirect($urlDetail, Response::HTTP_SEE_OTHER);
    }

    private function estMoi(User $compte): bool
    {
        $moi = $this->getUser();

        return $moi instanceof User && $moi->getId()->equals($compte->getId());
    }
}
