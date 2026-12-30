<?php

namespace App\Form;

use App\Entity\Ticket;
use App\Service\Galerie;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ContactType extends AbstractType
{
    public const PHOTOS_MAX = 6;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('genre', ChoiceType::class, ['label' => 'Votre demande', 'choices' => array_flip(Contact::GENRES), 'expanded' => true])
            ->add('bateau', TextType::class, ['label' => 'Nom du bateau', 'required' => false, 'attr' => ['placeholder' => 'Jecrhys']])
            ->add('immatriculation', TextType::class, ['label' => 'Immatriculation (facultatif)', 'required' => false, 'attr' => ['placeholder' => 'ST C30893']])
            ->add('place', TextType::class, ['label' => 'Ponton et place', 'required' => false, 'attr' => ['placeholder' => 'I49']])
            ->add('type', ChoiceType::class, ['label' => 'Domaine', 'choices' => array_flip(['autre' => 'Je ne sais pas'] + Ticket::TYPES), 'required' => true])
            ->add('urgent', CheckboxType::class, ['label' => "C'est urgent", 'required' => false])
            ->add('present', CheckboxType::class, ['label' => 'Je veux être à bord', 'required' => false])
            ->add('modele', TextType::class, ['label' => 'Bateau et moteur', 'required' => false, 'attr' => ['placeholder' => 'Vedette 7 m, hors-bord 150 ch']])
            ->add('message', TextareaType::class, ['label' => 'Votre besoin', 'attr' => ['rows' => 5, 'placeholder' => 'Ce qui se passe, depuis quand, ce que vous avez déjà essayé']])
            ->add('prenom', TextType::class, ['label' => 'Prénom', 'attr' => ['autocomplete' => 'given-name']])
            ->add('nom', TextType::class, ['label' => 'Nom', 'attr' => ['autocomplete' => 'family-name']])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'attr' => ['autocomplete' => 'tel']])
            ->add('email', EmailType::class, ['label' => 'Email', 'attr' => ['autocomplete' => 'email']])
            ->add('photos', FileType::class, [
                'label' => 'Photos (facultatif)',
                'mapped' => false,
                'required' => false,
                'multiple' => true,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'data-photos-target' => 'fichiers'],
                'constraints' => [new Assert\Count(max: self::PHOTOS_MAX, maxMessage: 'Joignez {{ limit }} photos au maximum.'), new Assert\All([Galerie::contrainte()])],
            ])
            ->add('accord', CheckboxType::class, [
                'label' => "J'accepte que ces informations servent à traiter ma demande.",
                'mapped' => false,
                'constraints' => [new Assert\IsTrue(message: 'Cochez cette case pour envoyer votre demande.')],
            ])
            // Champ piège, caché aux visiteurs : seuls les robots le remplissent
            ->add('siteWeb', TextType::class, ['label' => 'Laissez ce champ vide', 'mapped' => false, 'required' => false, 'attr' => ['tabindex' => -1, 'autocomplete' => 'off']]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Contact::class,
            'validation_groups' => static fn (FormInterface $form) => ['Default', $form->getData()->genre ?? Contact::INTERVENTION],
        ]);
    }
}
