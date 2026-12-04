<?php

declare(strict_types=1);

namespace App\Form\Type;

use App\Form\DataTransformer\EurosEnCentimesTransformer;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Prix saisi en euros, stocké en centimes (`int`), sans passer par un float (remplace MoneyType).
 *
 * @extends AbstractType<int>
 */
final class PrixEnEurosType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new EurosEnCentimesTransformer());
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'compound' => false,
            'invalid_message' => 'Saisissez un prix en euros, par exemple 16500 ou 16500,50.',
            'attr' => ['inputmode' => 'decimal', 'autocomplete' => 'off'],
        ]);
    }

    public function getParent(): string
    {
        return TextType::class;
    }
}
