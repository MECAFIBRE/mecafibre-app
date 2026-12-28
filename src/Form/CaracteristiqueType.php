<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

class CaracteristiqueType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('cle', TextType::class, ['label' => 'Caractéristique', 'required' => false, 'empty_data' => '', 'attr' => ['placeholder' => 'Couchettes']])
            ->add('valeur', TextType::class, ['label' => 'Valeur', 'required' => false, 'empty_data' => '', 'attr' => ['placeholder' => '4']]);
    }
}
