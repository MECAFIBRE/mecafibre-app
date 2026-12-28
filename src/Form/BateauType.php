<?php

namespace App\Form;

use App\Entity\Bateau;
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

class BateauType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $texte = static fn (string $label, int $max, string $exemple = '') => [
            'label' => $label,
            'constraints' => [new Assert\Length(max: $max)],
            'attr' => ['maxlength' => $max, 'placeholder' => $exemple],
        ];

        $builder
            ->add('nom', TextType::class, ['empty_data' => ''] + $texte("Titre de l'annonce", 180, 'Vedette pêche-promenade 8,10 m'))
            ->add('type', ChoiceType::class, ['label' => 'Type', 'choices' => array_combine(Bateau::TYPES, Bateau::TYPES), 'placeholder' => 'Choisir', 'empty_data' => ''])
            ->add('prix', IntegerType::class, [
                'label' => 'Prix (€)',
                'attr' => ['min' => 0],
                'constraints' => [new Assert\NotNull(message: 'Indiquez un prix.'), new Assert\LessThan(100000000, message: 'Ce prix est trop élevé.')],
                // Bateau::setPrix() refuse null : la contrainte ci-dessus affiche l'erreur à la place
                'setter' => static function (Bateau $bateau, ?int $prix): void {
                    if (null !== $prix) {
                        $bateau->setPrix($prix);
                    }
                },
            ])
            ->add('annee', TextType::class, ['required' => false] + $texte('Année', 60, '2016'))
            ->add('longueur', TextType::class, ['required' => false] + $texte('Longueur', 60, '8,10 m'))
            ->add('moteur', TextType::class, ['required' => false] + $texte('Moteur', 180, 'Hors-bord 200 ch, 420 h'))
            ->add('port', TextType::class, ['empty_data' => ''] + $texte('Port', 120, 'Hendaye'))
            ->add('description', TextareaType::class, ['label' => 'Description', 'required' => false, 'help' => 'Laissez une ligne vide pour commencer un nouveau paragraphe.', 'attr' => ['rows' => 7]])
            ->add('travaux', TextareaType::class, ['label' => "Travaux faits par l'atelier", 'required' => false, 'help' => 'Un travail par ligne.', 'attr' => ['rows' => 4]])
            ->add('caracteristiques', CollectionType::class, ['label' => false, 'entry_type' => CaracteristiqueType::class, 'entry_options' => ['label' => false], 'allow_add' => true, 'allow_delete' => true])
            ->add('publie', CheckboxType::class, ['label' => 'Visible sur le site', 'required' => false])
            ->add('vendu', CheckboxType::class, ['label' => 'Vendu', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Bateau::class]);
    }
}
