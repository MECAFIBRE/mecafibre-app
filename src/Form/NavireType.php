<?php

namespace App\Form;

use App\Entity\MoteurNavire;
use App\Entity\Navire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class NavireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $facultatif = static fn (string $label, string $exemple = '') => ['label' => $label, 'required' => false, 'attr' => ['placeholder' => $exemple]];

        $builder
            ->add('nom', TextType::class, ['label' => 'Nom du bateau', 'empty_data' => '', 'attr' => ['maxlength' => 80]])
            ->add('immatriculation', TextType::class, $facultatif('Immatriculation', 'ST C30893'))
            ->add('type', ChoiceType::class, ['label' => 'Type', 'required' => false, 'choices' => array_flip(Navire::TYPES), 'placeholder' => 'Non précisé'])
            ->add('constructeur', TextType::class, $facultatif('Constructeur', 'Beneteau'))
            ->add('modele', TextType::class, $facultatif('Modèle', 'Antares 6,40'))
            ->add('annee', IntegerType::class, $facultatif('Année', '2008'))
            ->add('longueur', TextType::class, $facultatif('Longueur', '6,40 m'))
            ->add('largeur', TextType::class, $facultatif('Largeur', '2,48 m'))
            ->add('tirantEau', TextType::class, $facultatif("Tirant d'eau", '0,60 m'))
            ->add('poids', TextType::class, $facultatif('Poids', '1 500 kg'))
            ->add('port', TextType::class, $facultatif('Port', 'Hendaye'))
            ->add('ponton', TextType::class, $facultatif('Ponton', 'I'))
            ->add('place', TextType::class, $facultatif('Place', '49'))
            ->add('situation', ChoiceType::class, ['label' => 'Situation', 'required' => false, 'choices' => array_flip(Navire::SITUATIONS), 'placeholder' => 'Non précisée'])
            ->add('moteurs', CollectionType::class, ['label' => false, 'entry_type' => MoteurNavireType::class, 'entry_options' => ['label' => false], 'allow_add' => true, 'allow_delete' => true, 'by_reference' => false, 'delete_empty' => static fn (?MoteurNavire $moteur) => null === $moteur || $moteur->estVide()])
            ->add('clesAtelier', CheckboxType::class, ['label' => "Clés à l'atelier", 'required' => false])
            ->add('crochet', TextType::class, $facultatif('Numéro de crochet', '12'))
            ->add('notes', TextareaType::class, ['label' => 'Notes internes', 'required' => false, 'help' => "Pas de code d'accès ni de coordonnées bancaires.", 'attr' => ['rows' => 3]])
            ->add('forcer', CheckboxType::class, ['label' => "J'ai vérifié, c'est bien une autre fiche", 'mapped' => false, 'required' => false]);

        foreach (Navire::REFERENCES as $code => $libelle) {
            $builder->add($code, TextType::class, ['label' => $libelle, 'required' => false, 'property_path' => "references[$code]", 'constraints' => [new Assert\Length(max: 180)]]);
        }

        if ($options['avec_proprietaire']) {
            $builder->add('proprietaire', ChoixProprietaireType::class, ['label' => false, 'mapped' => false]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Navire::class, 'avec_proprietaire' => false])->setAllowedTypes('avec_proprietaire', 'bool');
    }
}
