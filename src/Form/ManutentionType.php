<?php

namespace App\Form;

use App\Entity\Manutention;
use App\Entity\Navire;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class ManutentionType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $date = ['input' => 'datetime_immutable', 'required' => false, 'attr' => ['step' => 900]];

        $builder
            ->add('navire', EntityType::class, [
                'label' => 'Bateau enregistré',
                'class' => Navire::class,
                'query_builder' => static fn (EntityRepository $depot) => $depot->createQueryBuilder('n')->orderBy('n.nomCompare', 'ASC'),
                'choice_label' => static fn (Navire $n) => $n->getNom().($n->getImmatriculation() ? ', '.$n->getImmatriculation() : ''),
                'placeholder' => 'Aucun, j\'écris son nom',
                'required' => false,
                'attr' => ['data-controller' => 'liste-recherche', 'data-liste-recherche-invite-value' => 'Cherchez par nom ou immatriculation'],
            ])
            ->add('bateauNom', TextType::class, ['label' => "Ou nom du bateau, s'il n'a pas de fiche", 'required' => false])
            ->add('miseATerre', DateTimeType::class, ['label' => 'Mise à terre'] + $date)
            ->add('miseAFlot', DateTimeType::class, ['label' => 'Mise à flot', 'help' => "Laissez vide si la date n'est pas encore fixée."] + $date)
            ->add('lieu', TextType::class, ['label' => 'Lieu ou moyen de levage', 'required' => false])
            ->add('notes', TextareaType::class, ['label' => 'Notes', 'required' => false, 'attr' => ['rows' => 3]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Manutention::class]);
    }
}
