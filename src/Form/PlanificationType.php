<?php

namespace App\Form;

use App\Entity\Intervenant;
use App\Repository\IntervenantRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PlanificationType extends AbstractType
{
    public function __construct(private readonly IntervenantRepository $intervenants)
    {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('heures', NumberType::class, ['label' => 'Durée estimée (heures)', 'help' => 'Durée sur place, la même pour chaque personne.', 'html5' => true, 'attr' => ['min' => 0.25, 'step' => 0.25]])
            ->add('debut', DateTimeType::class, ['label' => 'Début', 'input' => 'datetime_immutable', 'required' => false, 'attr' => ['step' => 900]])
            ->add('intervenants', EntityType::class, [
                'label' => 'Qui intervient ?',
                'class' => Intervenant::class,
                'choices' => $this->intervenants->actifs(),
                'choice_label' => 'prenom',
                'multiple' => true,
                'expanded' => true,
                'required' => false,
            ])
            ->add('forcer', CheckboxType::class, ['label' => "Planifier quand même si quelqu'un est pris ou absent", 'required' => false])
            ->add('planifier', SubmitType::class, ['label' => 'Attribuer et planifier'])
            ->add('creneau', SubmitType::class, ['label' => 'Trouver le premier créneau libre'])
            ->add('estimer', SubmitType::class, ['label' => "Garder seulement l'estimation"]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Planification::class,
            'validation_groups' => static fn (FormInterface $form) => $form->get('planifier')->isClicked() ? ['Default', 'planifier'] : ['Default'],
        ]);
    }
}
