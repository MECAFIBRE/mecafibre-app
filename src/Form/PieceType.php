<?php

namespace App\Form;

use App\Entity\Piece;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class PieceType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('nom', TextType::class, ['label' => 'Nom de la pièce', 'empty_data' => '', 'constraints' => [new Assert\Length(max: 180)], 'attr' => ['maxlength' => 180, 'placeholder' => 'Hélice aluminium 14 x 19']])
            ->add('reference', TextType::class, ['label' => 'Référence', 'required' => false, 'constraints' => [new Assert\Length(max: 120)], 'attr' => ['maxlength' => 120]])
            ->add('categorie', ChoiceType::class, ['label' => 'Catégorie', 'choices' => array_combine(Piece::CATEGORIES, Piece::CATEGORIES), 'placeholder' => 'Choisir', 'empty_data' => ''])
            ->add('etat', ChoiceType::class, ['label' => 'État', 'choices' => array_combine(Piece::ETATS, Piece::ETATS), 'placeholder' => 'Choisir', 'empty_data' => ''])
            ->add('prix', IntegerType::class, ['label' => 'Prix TTC (€)', 'required' => false, 'help' => 'Vide : « Prix sur demande ».', 'attr' => ['min' => 0], 'constraints' => [new Assert\LessThan(100000000, message: 'Ce prix est trop élevé.')]])
            ->add('description', TextareaType::class, ['label' => 'Description et compatibilité', 'required' => false, 'attr' => ['rows' => 4, 'placeholder' => 'Hors-bord 115 à 150 ch, moyeu 15 cannelures']])
            ->add('fichierPhoto', FileType::class, [
                'label' => 'Photo',
                'mapped' => false,
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'data-photos-target' => 'fichiers'],
                'constraints' => [new Assert\Image(maxSize: '10M', mimeTypes: ['image/jpeg', 'image/png', 'image/webp'], mimeTypesMessage: 'Utilisez une image JPEG, PNG ou WebP.')],
            ])
            ->add('retirerPhoto', CheckboxType::class, ['label' => 'Retirer la photo actuelle', 'mapped' => false, 'required' => false])
            ->add('disponible', CheckboxType::class, ['label' => 'En stock', 'required' => false])
            ->add('publie', CheckboxType::class, ['label' => 'Visible sur le site', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Piece::class]);
    }
}
