<?php

namespace App\Form;

use App\Entity\Navire;
use App\Entity\ProprieteNavire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/** Vente d'un navire. Donne « le », « partants » et « proprietaire ». */
class ChangementProprietaireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $actuelles = array_values($options['navire']->getProprietes()->filter(static fn (ProprieteNavire $p) => $p->estActuelle())->toArray());

        $builder
            ->add('le', DateType::class, ['label' => 'Date du changement', 'input' => 'datetime_immutable', 'constraints' => [
                new Assert\NotNull(message: 'Indiquez la date du changement.'), new Assert\LessThanOrEqual('today', message: 'Cette date est dans le futur.'),
            ]])
            ->add('partants', ChoiceType::class, [
                'label' => 'Qui ne possède plus ce navire ?', 'choices' => $actuelles, 'data' => $actuelles, 'multiple' => true, 'expanded' => true,
                'choice_label' => static fn (ProprieteNavire $p) => $p->getProprietaire()->getNom(), 'choice_value' => static fn (?ProprieteNavire $p) => (string) $p?->getId(),
                'constraints' => [new Assert\Count(min: 1, minMessage: 'Cochez au moins un propriétaire qui part.')],
            ])
            ->add('proprietaire', ChoixProprietaireType::class, ['label' => false])
            ->add('forcer', CheckboxType::class, ['label' => "J'ai vérifié, c'est bien une autre personne", 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('navire')->setAllowedTypes('navire', Navire::class);
    }
}
