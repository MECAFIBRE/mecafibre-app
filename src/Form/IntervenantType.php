<?php

namespace App\Form;

use App\Entity\Intervenant;
use App\Entity\Ticket;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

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
            ->add('actif', CheckboxType::class, ['label' => "Fait partie de l'équipe en ce moment", 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervenant::class]);
    }
}
