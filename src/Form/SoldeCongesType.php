<?php

namespace App\Form;

use App\Entity\Intervenant;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class SoldeCongesType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('congesDepuis', DateType::class, [
                'label' => 'Solde connu au',
                'help' => "Le lendemain de la dernière fiche de paie, par exemple le 1er janvier pour celle de décembre. Pour une embauche, le premier jour de travail, avec 0 et 0.",
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotNull(message: 'Indiquez la date de ce solde.'), new Assert\LessThanOrEqual('+2 months', message: 'Cette date est trop éloignée.')],
            ])
            ->add('congesPrecedents', NumberType::class, [
                'label' => 'Jours restants des périodes passées',
                'help' => '« Congés N-1, solde » sur la fiche de paie.',
                'scale' => 2,
            ])
            ->add('congesEnCours', NumberType::class, [
                'label' => 'Jours acquis dans la période en cours',
                'help' => '« Congés N, acquis » sur la fiche de paie, moins ceux déjà pris.',
                'scale' => 2,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervenant::class]);
    }
}
