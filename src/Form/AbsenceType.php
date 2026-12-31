<?php

namespace App\Form;

use App\Entity\DemandeConge;
use App\Entity\Intervenant;
use App\Repository\IntervenantRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Absence saisie par un responsable. */
class AbsenceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('intervenant', EntityType::class, [
                'label' => 'Salarié',
                'class' => Intervenant::class,
                'choice_label' => 'prenom',
                'placeholder' => 'Choisir',
                'query_builder' => static fn (IntervenantRepository $intervenants) => $intervenants->createQueryBuilder('i')
                    ->andWhere('i.actif = true AND i.type = :type')->setParameter('type', Intervenant::TYPE_SALARIE)
                    ->orderBy('i.prenom', 'ASC'),
            ])
            ->add('type', ChoiceType::class, ['label' => "Type d'absence", 'choices' => array_flip(DemandeConge::TYPES)])
            ->add('debut', DateType::class, ['label' => "Premier jour d'absence", 'input' => 'datetime_immutable'])
            ->add('fin', DateType::class, ['label' => "Dernier jour d'absence", 'input' => 'datetime_immutable']);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => DemandeConge::class]);
    }
}
