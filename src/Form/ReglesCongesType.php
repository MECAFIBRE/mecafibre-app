<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ReglesCongesType extends AbstractType
{
    private const MOIS = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $ouvrables = 'En jours ouvrables.';

        $builder
            ->add('unite', ChoiceType::class, [
                'label' => 'Les congés se comptent en',
                'choices' => ['Jours ouvrables (du lundi au samedi)' => ReglesConges::OUVRABLES, 'Jours ouvrés (du lundi au vendredi)' => ReglesConges::OUVRES],
                'help' => 'En jours ouvrés, les nombres ci-dessous sont convertis automatiquement (30 ouvrables = 25 ouvrés). Si vous changez de mode, ressaisissez aussi les soldes de départ.',
            ])
            ->add('moisDebut', ChoiceType::class, ['label' => 'La période commence le 1er', 'choices' => array_combine(self::MOIS, range(1, 12))])
            ->add('parMois', NumberType::class, ['label' => 'Jours acquis par mois', 'help' => $ouvrables, 'scale' => 2])
            ->add('maximum', NumberType::class, ['label' => 'Maximum par période', 'help' => $ouvrables, 'scale' => 2])
            ->add('parMoisMaladie', NumberType::class, ['label' => 'Jours acquis par mois de maladie', 'help' => $ouvrables, 'scale' => 2])
            ->add('maximumMaladie', NumberType::class, ['label' => 'Maximum par période pour la maladie', 'help' => $ouvrables, 'scale' => 2])
            ->add('moisRappel', IntegerType::class, ['label' => 'Rappeler les jours à prendre, en mois avant la fin de la période']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ReglesConges::class]);
    }
}
