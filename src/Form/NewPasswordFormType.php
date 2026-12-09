<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\NewPasswordData;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<NewPasswordData>
 */
final class NewPasswordFormType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('plainPassword', RepeatedType::class, [
            'type' => PasswordType::class,
            'first_options' => [
                'label' => 'formulaire.nouveau_mot_de_passe',
                'help' => 'formulaire.mot_de_passe_aide',
                'attr' => ['autocomplete' => 'new-password', 'minlength' => 12],
            ],
            'second_options' => [
                'label' => 'formulaire.nouveau_mot_de_passe_confirmation',
                'attr' => ['autocomplete' => 'new-password'],
            ],
            'invalid_message' => 'mot_de_passe.different',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => NewPasswordData::class]);
    }
}
