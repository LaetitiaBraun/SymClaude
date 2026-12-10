<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\AjustementStockData;
use App\Entity\Product;
use App\Entity\User;
use App\Enum\Langue;
use App\Form\Admin\AjustementStockType;
use App\Form\Type\PrixEnEurosType;
use App\Service\Admin\StockAdjuster;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\BooleanFilter;
use EasyCorp\Bundle\EasyAdminBundle\Filter\EntityFilter;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Validator\Constraints as Assert;
use Vich\UploaderBundle\Form\Type\VichImageType;

/**
 * Pianos du catalogue (ADR 0007, §§ 3, 4, 8). Pas de suppression : retrait par `active = false` (ADR 0004).
 *
 * @extends AbstractCrudController<Product>
 */
#[AdminRoute(path: 'pianos', name: 'piano', options: ['requirements' => ['entityId' => Requirement::UUID]])]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class ProductCrudController extends AbstractCrudController
{
    use ActionAdminTrait;

    public function __construct(
        private readonly StockAdjuster $stockAdjuster,
        private readonly AdminUrlGeneratorInterface $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Product::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('piano')
            ->setEntityLabelInPlural('pianos')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'nameEn', 'nameJa', 'description'])
            ->setPaginatorPageSize(30)
            ->setDateTimeFormat(DateTimeField::FORMAT_SHORT, DateTimeField::FORMAT_SHORT);
    }

    public function configureActions(Actions $actions): Actions
    {
        $ajuster = Action::new('ajusterStock', 'Ajuster le stock', 'fa fa-boxes-stacked')
            ->linkToCrudAction('ajusterStock')
            ->addCssClass('btn btn-primary');

        return $actions
            ->disable(Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_DETAIL, $ajuster)
            ->add(Crud::PAGE_INDEX, $ajuster);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(EntityFilter::new('category', 'Catégorie'))
            ->add(BooleanFilter::new('active', 'Actif'));
    }

    public function configureFields(string $pageName): iterable
    {
        // Onglets de langue (ADR 0010 § 2) : le français porte les champs communs, l'anglais et le japonais
        // seulement les traductions, facultatives (vides, le texte français s'affiche sur le site).
        yield FormField::addTab('Français');

        yield TextField::new('id', 'Identifiant')
            ->onlyOnDetail();

        yield TextField::new('name', 'Nom');

        yield AssociationField::new('category', 'Catégorie')
            ->setRequired(true);

        // Prix saisi en euros, stocké en centimes (ADR 0007, § 4) : aucun float.
        yield Field::new('priceInCents', 'Prix')
            ->setFormType(PrixEnEurosType::class)
            ->setTemplatePath('admin/field/prix.html.twig');

        // Stock : lecture seule sur index et détail ; « Stock initial » seulement à la création (ADR 0007, § 3).
        yield IntegerField::new('stock', 'Stock')
            ->hideOnForm();

        yield IntegerField::new('stock', 'Stock initial')
            ->onlyWhenCreating()
            ->setFormTypeOption('empty_data', '0')
            ->setFormTypeOption('constraints', [new Assert\Range(min: 0, max: 10_000)]);

        yield TextareaField::new('description', 'Description')
            ->hideOnIndex();

        // Colonne d'index : langues dont une traduction manque (nom, ou description quand le français en a une).
        yield Field::new('languesSansTraduction', 'Traductions manquantes')
            ->onlyOnIndex()
            ->formatValue(static fn (mixed $langues): string => \is_array($langues) && [] !== $langues
                ? implode(', ', array_map(static fn (Langue $l): string => $l->libelle(), $langues))
                : '—');

        yield BooleanField::new('active', 'Actif')
            ->renderAsSwitch(false);

        // Affichage : nom de fichier seul, chemin absolu servi par nginx (ADR 0007, § 8).
        yield ImageField::new('imageFilename', 'Image')
            ->setBasePath('/uploads/products')
            ->hideOnForm();

        yield TextField::new('imageFile', 'Image')
            ->setFormType(VichImageType::class)
            ->setFormTypeOptions(['allow_delete' => false, 'download_uri' => false])
            ->onlyOnForms();

        yield DateTimeField::new('createdAt', 'Créé le')
            ->hideOnForm();

        yield DateTimeField::new('updatedAt', 'Modifié le')
            ->hideOnForm();

        yield FormField::addTab('English');

        yield TextField::new('nameEn', 'Nom (anglais)')
            ->setRequired(false)
            ->hideOnIndex();

        yield TextareaField::new('descriptionEn', 'Description (anglais)')
            ->setRequired(false)
            ->hideOnIndex();

        yield FormField::addTab('日本語');

        yield TextField::new('nameJa', 'Nom (japonais)')
            ->setRequired(false)
            ->hideOnIndex();

        yield TextareaField::new('descriptionJa', 'Description (japonais)')
            ->setRequired(false)
            ->hideOnIndex();
    }

    /**
     * Ajustement du stock par variation signée (ADR 0007, § 3) : GET = formulaire, POST = application atomique.
     * Le jeton CSRF (`admin_stock_<uuid>`) est propre au piano ; un formulaire invalide est réaffiché (422).
     *
     * @param AdminContext<Product> $context
     */
    #[AdminRoute(path: '/{entityId}/ajuster-stock', name: 'ajuster_stock', options: ['methods' => ['GET', 'POST']])]
    public function ajusterStock(AdminContext $context, Request $request): Response
    {
        $piano = $context->getEntity()->getInstance();
        \assert($piano instanceof Product);

        $administrateur = $this->getUser();
        \assert($administrateur instanceof User);

        $urlDetail = $this->urlDetail($this->urls, self::class, $piano->getId());
        $donnees = new AjustementStockData();
        $formulaire = $this->createForm(AjustementStockType::class, $donnees, [
            'csrf_token_id' => 'admin_stock_'.$piano->getId()->toRfc4122(),
        ])->handleRequest($request);

        if ($formulaire->isSubmitted() && $formulaire->isValid()) {
            $variation = (int) $donnees->delta;
            $stock = $this->stockAdjuster->ajuster($piano, $variation, $administrateur->getId()->toRfc4122());

            if (null === $stock) {
                $this->addFlash('danger', 'Ajustement refusé : le stock ne peut pas devenir négatif ni dépasser la limite.');
            } else {
                $this->addFlash('success', \sprintf('Stock de « %s » ajusté de %+d : nouveau stock %d.', $piano->getName(), $variation, $stock));
            }

            return $this->redirect($urlDetail, Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/confirmation.html.twig', [
            'titre' => \sprintf('Ajuster le stock de « %s »', $piano->getName()),
            'texte' => \sprintf('Stock actuel : %d. La variation est appliquée de façon atomique, sans écraser une vente en cours.', $piano->getStock()),
            'details' => [],
            'token_id' => null,
            'libelle_bouton' => 'Appliquer la variation',
            'url_annulation' => $urlDetail,
            'destructive' => false,
            'formulaire' => $formulaire,
        ], new Response(status: $formulaire->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
