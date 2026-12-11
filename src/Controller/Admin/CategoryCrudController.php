<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Category;
use App\Enum\FormeDePiano;
use App\Enum\Langue;
use App\Repository\ProductRepository;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\KeyValueStore;
use EasyCorp\Bundle\EasyAdminBundle\Context\AdminContext;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Exception\EntityRemoveException;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Router\AdminUrlGeneratorInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Catégories de pianos. Suppression unitaire seulement si la catégorie est vide (ADR 0007, § 7).
 *
 * @extends AbstractCrudController<Category>
 */
#[AdminRoute(path: 'categories', name: 'categorie', options: ['requirements' => ['entityId' => Requirement::UUID]])]
#[IsGranted('ROLE_ADMIN')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
final class CategoryCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly ProductRepository $pianos,
        private readonly AdminUrlGeneratorInterface $urls,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('catégorie')
            ->setEntityLabelInPlural('catégories')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name'])
            ->setPaginatorPageSize(30);
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        // Onglets de langue (ADR 0010 § 2) : traductions facultatives, repli sur le français.
        yield FormField::addTab('Français');

        yield TextField::new('name', 'Nom');

        // Le slug est l'adresse du filtre du catalogue : posé à la création (vide = calculé depuis le nom),
        // verrouillé ensuite (changer le slug casserait les liens partagés, ADR 0011 § 1).
        $slug = TextField::new('slug', 'Slug')
            ->setRequired(false)
            ->setHelp(Crud::PAGE_EDIT === $pageName
                ? 'Le slug ne se modifie pas : le changer casserait les liens partagés vers le filtre du catalogue.'
                : 'Adresse du filtre du catalogue (minuscules, chiffres et tirets). Laissez vide pour le calculer depuis le nom.');
        if (Crud::PAGE_EDIT === $pageName) {
            $slug->setFormTypeOption('disabled', true);
        }
        yield $slug;

        yield ChoiceField::new('forme', 'Forme')
            ->setChoices(array_combine(
                array_map(static fn (FormeDePiano $f): string => $f->libelle(), FormeDePiano::cases()),
                FormeDePiano::cases(),
            ))
            ->renderAsBadges()
            ->setHelp('Détermine le son des pianos de cette catégorie.');

        yield Field::new('languesSansTraduction', 'Traductions manquantes')
            ->onlyOnIndex()
            ->formatValue(static fn (mixed $langues): string => \is_array($langues) && [] !== $langues
                ? implode(', ', array_map(static fn (Langue $l): string => $l->libelle(), $langues))
                : '—');

        yield FormField::addTab('English');

        yield TextField::new('nameEn', 'Nom (anglais)')
            ->setRequired(false)
            ->hideOnIndex();

        yield FormField::addTab('日本語');

        yield TextField::new('nameJa', 'Nom (japonais)')
            ->setRequired(false)
            ->hideOnIndex();
    }

    /**
     * Garde-fou avant suppression : une catégorie qui contient encore des pianos n'est pas supprimée.
     * La clé étrangère (RESTRICT) reste le dernier rempart : sa violation est interceptée ici.
     *
     * @param AdminContext<Category> $context
     */
    public function delete(AdminContext $context): KeyValueStore|Response
    {
        $categorie = $context->getEntity()->getInstance();

        if ($categorie instanceof Category) {
            $nombre = $this->pianos->count(['category' => $categorie]);
            if ($nombre > 0) {
                $this->addFlash('danger', \sprintf(
                    'La catégorie « %s » contient encore %d piano(s) : réaffectez-les à une autre catégorie avant de la supprimer.',
                    $categorie->getName(),
                    $nombre,
                ));

                return $this->redirect($this->urlIndex());
            }
        }

        try {
            return parent::delete($context);
        } catch (EntityRemoveException) {
            $this->addFlash('danger', 'Cette catégorie ne peut pas être supprimée : des pianos la référencent encore.');

            return $this->redirect($this->urlIndex());
        }
    }

    private function urlIndex(): string
    {
        return $this->urls->setController(self::class)->setAction(Action::INDEX)->generateUrl();
    }
}
