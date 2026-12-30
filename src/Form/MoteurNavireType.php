<?php

namespace App\Form;

use App\Entity\MoteurNavire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class MoteurNavireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('marque', TextType::class, ['label' => 'Marque', 'required' => false])
            ->add('modele', TextType::class, ['label' => 'Modèle', 'required' => false])
            ->add('numeroSerie', TextType::class, ['label' => 'Numéro de série', 'required' => false])
            ->add('annee', IntegerType::class, ['label' => 'Année', 'required' => false])
            ->add('heures', IntegerType::class, ['label' => 'Heures', 'required' => false, 'attr' => ['min' => 0]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => MoteurNavire::class]);
    }
}
