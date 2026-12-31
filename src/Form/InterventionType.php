<?php

namespace App\Form;

use App\Entity\Intervenant;
use App\Entity\Intervention;
use App\Entity\Ticket;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class InterventionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var Intervention $intervention */
        $intervention = $builder->getData();
        $dejaChoisis = $intervention->getIntervenants()->map(static fn (Intervenant $i) => $i->getId())->toArray();
        $minutes = $intervention->getMinutes();
        $duTicket = null !== $intervention->getTicket();
        $aPlusieurs = $duTicket && \count($intervention->getTicket()->getAffectations()) > 1;

        $builder
            ->add('jour', DateType::class, ['label' => 'Date', 'input' => 'datetime_immutable'])
            ->add('type', ChoiceType::class, ['label' => 'Type de travaux', 'choices' => array_flip(Ticket::TYPES), 'placeholder' => 'Choisir'])
            ->add('description', TextareaType::class, ['label' => 'Travail fait', 'help' => "Ce texte figure dans le PDF de l'historique. N'y mettez ni nom, ni téléphone.", 'attr' => ['rows' => 5]])
            ->add('intervenants', EntityType::class, [
                'label' => 'Fait par', 'class' => Intervenant::class, 'choice_label' => 'prenom', 'multiple' => true, 'expanded' => true, 'required' => false, 'by_reference' => false,
                'query_builder' => static fn (EntityRepository $depot) => $depot->createQueryBuilder('i')->andWhere('i.actif = true OR i.id IN (:choisis)')->setParameter('choisis', $dejaChoisis ?: [0])->orderBy('i.prenom', 'ASC'),
            ])
            ->add('heures', NumberType::class, [
                'label' => 'Temps passé (heures)', 'mapped' => false, 'required' => $duTicket, 'html5' => true, 'scale' => 2,
                'data' => null === $minutes ? null : $minutes / 60,
                'disabled' => $aPlusieurs,
                'help' => $aPlusieurs ? "C'est le total du ticket. Il se corrige sur le ticket, personne par personne." : ($duTicket ? "C'est le temps du ticket : une correction ici le change aussi." : null),
                'attr' => ['min' => 0.25, 'step' => 'any'],
                'constraints' => [new Assert\Range(min: 0.01, max: 1000, notInRangeMessage: 'Vérifiez le temps passé.'), ...($duTicket ? [new Assert\NotNull(message: 'Indiquez le temps passé.')] : [])],
            ])
            ->add('heuresMoteur', IntegerType::class, ['label' => 'Heures moteur', 'required' => false, 'attr' => ['min' => 0]])
            ->add('reference', TextType::class, ['label' => 'Numéro de devis ou facture', 'required' => false])
            ->add('pieces', TextareaType::class, ['label' => 'Pièces utilisées', 'required' => false, 'attr' => ['rows' => 3]])
            ->add('aPrevoir', TextareaType::class, ['label' => 'Travaux à prévoir', 'required' => false, 'attr' => ['rows' => 3]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Intervention::class]);
    }
}
