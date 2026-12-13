<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\ActionAdminData;
use App\Entity\Order;
use App\Enum\MotifAnnulation;
use App\Enum\OrderStatus;
use App\Enum\RefundOutcome;
use App\Service\Admin\ApercuRemboursement;
use App\Service\OrderRefundService;
use App\Workflow\OrderContext;
use App\Workflow\OrderTransition;
use App\Workflow\OrderTransitioner;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Workflow\WorkflowInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Commandes (ADR 0007, § 5) : lecture seule et trois transitions (expédier, rembourser, annuler),
 * appliquées uniquement par OrderTransitioner. Le statut n'est jamais éditable ici.
 *
 * @extends AbstractCrudController<Order>
 */
#[AdminRoute(path: 'commandes', name: 'commande', options: ['requirements' => ['entityId' => Requirement::UUID]])]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class OrderCrudController extends AbstractCrudController
{
    use ActionAdminTrait;

    public function __construct(
        private readonly OrderTransitioner $transitioner,
        private readonly OrderRefundService $remboursements,
        private readonly ApercuRemboursement $apercuRemboursement,
        private readonly AdminUrlGeneratorInterface $urls,
        #[Target('order_process')]
        private readonly WorkflowInterface $orderProcess,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Order::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('commande')
            ->setEntityLabelInPlural('commandes')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setPaginatorPageSize(30)
            ->setDateTimeFormat(DateTimeField::FORMAT_SHORT, DateTimeField::FORMAT_SHORT);
    }

    public function configureActions(Actions $actions): Actions
    {
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE);

        $definitions = [
            ['expedier', 'Expédier', 'fa fa-truck', OrderTransition::SHIP, 'btn btn-primary'],
            ['rembourser', 'Rembourser', 'fa fa-rotate-left', OrderTransition::REFUND, 'btn btn-warning'],
            ['annuler', 'Annuler la commande', 'fa fa-ban', OrderTransition::CANCEL, 'btn btn-danger'],
        ];
        foreach ($definitions as [$methode, $libelle, $icone, $transition, $css]) {
            $action = Action::new($methode, $libelle, $icone)
                ->linkToCrudAction($methode)
                ->displayIf(fn (Order $order): bool => $this->orderProcess->can($order, $transition))
                ->addCssClass($css);
            $actions->add(Crud::PAGE_DETAIL, $action)->add(Crud::PAGE_INDEX, $action);
        }

        return $actions;
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(
            ChoiceFilter::new('status', 'Statut')
                ->setChoices(OrderStatus::cases())
                ->setFormTypeOption(
                    'value_type_options.choice_label',
                    fn (string $valeur): string => OrderStatus::from($valeur)->trans($this->translator),
                ),
        );
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('id', 'Référence');

        yield Field::new('user', 'Cliente')
            ->setTemplatePath('admin/field/cliente.html.twig');

        yield Field::new('status', 'Statut')
            ->setTemplatePath('admin/field/statut.html.twig');

        yield Field::new('totalInCents', 'Total')
            ->setTemplatePath('admin/field/prix.html.twig');

        yield DateTimeField::new('createdAt', 'Date');

        // Langue vue par la cliente à la commande, en lecture seule (ADR 0010 § 2) : celle du snapshot des lignes.
        yield Field::new('locale', 'Langue')
            ->setTemplatePath('admin/field/langue.html.twig');

        yield DateTimeField::new('shippedAt', 'Expédiée le')->onlyOnDetail();
        yield Field::new('carrier', 'Transporteur')
            ->setTemplatePath('admin/field/transporteur.html.twig')
            ->onlyOnDetail();
        yield TextField::new('trackingNumber', 'Numéro de suivi')->onlyOnDetail();
        yield DateTimeField::new('refundedAt', 'Remboursée le')->onlyOnDetail();
        yield TextField::new('refundReference', 'Référence du remboursement')->onlyOnDetail();
        yield DateTimeField::new('cancelledAt', 'Annulée le')->onlyOnDetail();
        yield Field::new('cancellationReason', 'Motif d\'annulation')
            ->setTemplatePath('admin/field/motif_annulation.html.twig')
            ->onlyOnDetail();

        yield Field::new('items', 'Lignes')
            ->setTemplatePath('admin/field/lignes_commande.html.twig')
            ->onlyOnDetail();
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/expedier', name: 'expedier', options: ['methods' => ['GET', 'POST']])]
    public function expedier(AdminContext $context, #[MapRequestPayload(acceptFormat: 'form')] ?ActionAdminData $data = null): Response
    {
        return $this->traiter($context, $data, OrderTransition::SHIP, 'Expédier', 'Marquer cette commande comme expédiée. Un transporteur et un numéro de suivi sont attribués automatiquement.', [], 'Confirmer l\'expédition');
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/rembourser', name: 'rembourser', options: ['methods' => ['GET', 'POST']])]
    public function rembourser(AdminContext $context, #[MapRequestPayload(acceptFormat: 'form')] ?ActionAdminData $data = null): Response
    {
        $order = $context->getEntity()->getInstance();
        \assert($order instanceof Order);

        return $this->traiter(
            $context,
            $data,
            OrderTransition::REFUND,
            'Rembourser',
            'Rembourser cette commande. Cette action est irréversible.',
            $this->apercuRemboursement->decrire($order),
            'Confirmer le remboursement',
            true,
        );
    }

    /**
     * @param AdminContext<Order> $context
     */
    #[AdminRoute(path: '/{entityId}/annuler', name: 'annuler', options: ['methods' => ['GET', 'POST']])]
    public function annuler(AdminContext $context, #[MapRequestPayload(acceptFormat: 'form')] ?ActionAdminData $data = null): Response
    {
        return $this->traiter($context, $data, OrderTransition::CANCEL, 'Annuler', 'Annuler cette commande en attente de paiement. Cette action est irréversible.', [], 'Confirmer l\'annulation', true);
    }

    /**
     * GET : page de confirmation. POST : jeton `admin_commande_<transition>_<uuid>` vérifié, puis transition
     * par OrderTransitioner (jamais d'écriture directe du statut). Redirection 303 vers le détail.
     *
     * @param list<string>        $details
     * @param AdminContext<Order> $context
     */
    private function traiter(AdminContext $context, ?ActionAdminData $data, string $transition, string $titre, string $texte, array $details, string $libelleBouton, bool $destructive = false): Response
    {
        $order = $context->getEntity()->getInstance();
        \assert($order instanceof Order);

        // Lu avant la transition : un échec dans un abonné réinitialise l'EntityManager.
        $id = $order->getId();
        $urlDetail = $this->urlDetail($this->urls, self::class, $id);
        $tokenId = \sprintf('admin_commande_%s_%s', $transition, $id->toRfc4122());

        if (!$context->getRequest()->isMethod('POST')) {
            return $this->pageConfirmation(\sprintf('%s la commande', $titre), $texte, $details, $tokenId, $libelleBouton, $urlDetail, $destructive);
        }

        if (!$this->jetonValide($tokenId, $data?->_token)) {
            return $this->refuserJeton($urlDetail);
        }

        $resultat = match ($transition) {
            OrderTransition::REFUND => $this->remboursements->rembourser($order),
            default => $this->transitioner->appliquer($order, $transition, OrderTransition::CANCEL === $transition ? [OrderContext::MOTIF_ANNULATION => MotifAnnulation::Administration] : [])
                ? RefundOutcome::Refunded
                : RefundOutcome::AlreadyProcessed,
        };

        match ($resultat) {
            RefundOutcome::Refunded => $this->addFlash('success', 'Transition appliquée : la commande est maintenant « '.$order->getStatus()->trans($this->translator).' ».'),
            RefundOutcome::AlreadyProcessed => $this->addFlash('info', 'Cette commande a déjà été traitée : aucune modification.'),
            RefundOutcome::GatewayRefused => $this->addFlash('error', 'La passerelle de paiement a refusé le remboursement : la commande n\'a pas été modifiée.'),
        };

        return $this->redirect($urlDetail, Response::HTTP_SEE_OTHER);
    }
}
