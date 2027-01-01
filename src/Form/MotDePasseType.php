<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\Validator\Constraints\UserPassword;
use Symfony\Component\Validator\Constraints as Assert;

/** L'option « actuel » demande aussi le mot de passe en cours. */
class MotDePasseType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['actuel']) {
            $builder->add('actuel', PasswordType::class, [
                'label' => 'Mot de passe actuel',
                'attr' => ['autocomplete' => 'current-password'],
                'constraints' => [new UserPassword(message: "Ce n'est pas votre mot de passe actuel.")],
            ]);
        }

        $builder->add('nouveau', RepeatedType::class, [
            'type' => PasswordType::class,
            'invalid_message' => 'Les deux mots de passe ne sont pas identiques.',
            'options' => ['attr' => ['autocomplete' => 'new-password']],
            'first_options' => ['label' => 'Nouveau mot de passe', 'help' => '12 caractères au moins. Une phrase de quatre ou cinq mots convient très bien.'],
            'second_options' => ['label' => 'Le même, une deuxième fois'],
            'constraints' => [new Assert\Sequentially([
                new Assert\NotBlank(message: 'Choisissez un mot de passe.'),
                new Assert\Length(min: 12, max: 200, minMessage: 'Il faut 12 caractères au moins.', maxMessage: 'Ce mot de passe est trop long.'),
                new Assert\PasswordStrength(minScore: Assert\PasswordStrength::STRENGTH_WEAK, message: 'Ce mot de passe est trop simple. Allongez-le, ou ajoutez des majuscules et des chiffres.'),
            ])],
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['actuel' => false])->setAllowedTypes('actuel', 'bool');
    }
}
