<?php

namespace App\Form;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class IntervenantType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('prenom', TextType::class, ['label' => 'Prénom', 'empty_data' => ''])
            ->add('type', ChoiceType::class, ['label' => 'Statut', 'choices' => array_flip(Intervenant::TYPES)])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'required' => false])
            ->add('couleur', ColorType::class, ['label' => "Couleur sur l'écran atelier"])
            ->add('specialites', ChoiceType::class, ['label' => 'Spécialités', 'choices' => array_flip(Ticket::TYPES), 'multiple' => true, 'expanded' => true, 'required' => false])
            ->add('actif', CheckboxType::class, ['label' => "Fait partie de l'équipe en ce moment", 'required' => false])
            ->add('heuresContrat', NumberType::class, [
                'label' => 'Horaire du contrat, en heures par semaine',
                'help' => 'Sert de référence aux compteurs de pointage. 35 h par défaut.',
                'scale' => 2,
                'mapped' => false,
                'required' => false,
                'data' => $options['heures_actuelles'],
                'constraints' => [new Assert\Range(min: 1, max: 48, notInRangeMessage: "L'horaire doit être compris entre {{ min }} et {{ max }} heures.")],
            ])
            ->add('nouveauCode', TextType::class, [
                'label' => 'Nouveau code de pointage',
                'help' => 'Quatre chiffres, à remettre au salarié. Laisser vide conserve le code actuel.',
                'mapped' => false,
                'required' => false,
                'attr' => ['inputmode' => 'numeric', 'maxlength' => 4, 'autocomplete' => 'off'],
                'constraints' => [new Assert\Regex(pattern: '/^\d{4}$/', message: 'Le code doit faire exactement quatre chiffres.')],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervenant::class, 'heures_actuelles' => 35.0]);
        $resolver->setAllowedTypes('heures_actuelles', 'float');
    }
}
