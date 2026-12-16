<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\ContactData;
use App\Enum\SujetContact;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ContactData>
 */
final class ContactFormType extends AbstractType
{
    /** Nom du champ piège (pot de miel) : masqué par la classe CSS `champ-piege`, jamais rempli par une personne. */
    public const CHAMP_PIEGE = 'site_web';

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, [
                'label' => 'contact.formulaire.nom',
                'attr' => ['autocomplete' => 'name', 'maxlength' => 100],
            ])
            ->add('email', EmailType::class, [
                'label' => 'formulaire.email',
                'attr' => ['autocomplete' => 'email', 'maxlength' => 180],
            ])
            ->add('sujet', EnumType::class, [
                'class' => SujetContact::class,
                'label' => 'contact.formulaire.sujet',
                'placeholder' => 'contact.formulaire.sujet_choisir',
                'choice_label' => static fn (SujetContact $sujet): string => 'contact.sujet.'.$sujet->value,
            ])
            ->add('message', TextareaType::class, [
                'label' => 'contact.formulaire.message',
                'attr' => ['rows' => 8, 'minlength' => 10, 'maxlength' => 3000],
            ])
            // Pot de miel : `display: none` (hors ordre de tabulation et lecteurs d'écran), sans style en ligne (CSP).
            ->add(self::CHAMP_PIEGE, TextType::class, [
                'mapped' => false,
                'required' => false,
                'label' => 'contact.formulaire.piege',
                'row_attr' => ['class' => 'champ-piege'],
                'attr' => ['autocomplete' => 'off', 'tabindex' => '-1'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ContactData::class]);
    }
}
