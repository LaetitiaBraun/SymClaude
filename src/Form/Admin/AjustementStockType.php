<?php

declare(strict_types=1);

namespace App\Form\Admin;

use App\Dto\Admin\AjustementStockData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Le `csrf_token_id` (`admin_stock_<uuid>`) est fourni par le contrôleur, propre au produit.
 *
 * @extends AbstractType<AjustementStockData>
 */
final class AjustementStockType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('delta', IntegerType::class, [
            'label' => 'Variation du stock (positive ou négative)',
            'help' => 'Par exemple 3 pour ajouter trois pianos, -2 pour en retirer deux.',
            'invalid_message' => 'Saisissez un nombre entier.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => AjustementStockData::class,
            'csrf_protection' => true,
            'csrf_field_name' => '_token',
            'csrf_token_id' => 'admin_stock',
        ]);
    }
}
