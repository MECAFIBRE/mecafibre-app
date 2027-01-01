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
                'label' => "Date d'embauche",
                'help' => "Les jours s'ajoutent chaque mois à partir de cette date. Pour partir d'une fiche de paie, indiquez plutôt le lendemain, par exemple le 1er janvier pour celle de décembre.",
                'input' => 'datetime_immutable',
                'constraints' => [new Assert\NotNull(message: 'Indiquez la date.'), new Assert\LessThanOrEqual('+2 months', message: 'Cette date est trop éloignée.')],
            ])
            ->add('congesDejaPris', NumberType::class, [
                'label' => 'Congés déjà pris depuis cette date',
                'help' => \sprintf('Le total, sans compter les absences déjà saisies dans le logiciel. En %s : une semaine de congés compte %d jours.', $options['regles']->uniteLibelle(), $options['regles']->enOuvres() ? 5 : 6),
                'scale' => 2,
            ])
            ->add('congesPrecedents', NumberType::class, [
                'label' => 'Fiche de paie : jours restants des périodes passées',
                'help' => '« Congés N-1, solde ». Laissez 0 si vous partez de la date d\'embauche.',
                'scale' => 2,
            ])
            ->add('congesEnCours', NumberType::class, [
                'label' => 'Fiche de paie : jours acquis dans la période en cours',
                'help' => '« Congés N, acquis », moins ceux déjà pris. Laissez 0 si vous partez de la date d\'embauche.',
                'scale' => 2,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervenant::class]);
        $resolver->setRequired('regles')->setAllowedTypes('regles', ReglesConges::class);
    }
}
