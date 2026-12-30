<?php

namespace App\Form;

use App\Entity\RappelEntretien;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class RappelEntretienType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('libelle', TextType::class, ['label' => 'Entretien à faire', 'attr' => ['placeholder' => 'Vidange moteur']])
            ->add('echeance', DateType::class, ['label' => 'À faire avant le', 'required' => false, 'input' => 'datetime_immutable'])
            ->add('heures', IntegerType::class, ['label' => 'Ou à ce nombre d\'heures moteur', 'required' => false, 'attr' => ['min' => 1]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => RappelEntretien::class]);
    }
}
