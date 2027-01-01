<?php

namespace App\Form;

use App\Entity\Ticket;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class TicketType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('bateauNom', TextType::class, ['label' => 'Nom du bateau', 'empty_data' => ''])
            ->add('immatriculation', TextType::class, ['label' => 'Immatriculation', 'required' => false])
            ->add('place', TextType::class, ['label' => 'Ponton et place', 'empty_data' => '', 'attr' => ['placeholder' => 'I49']])
            ->add('bateauModele', TextType::class, ['label' => 'Type et modèle', 'required' => false])
            ->add('type', ChoiceType::class, ['label' => "Type d'intervention", 'choices' => array_flip(Ticket::TYPES), 'placeholder' => 'Choisir', 'empty_data' => ''])
            ->add('urgent', CheckboxType::class, ['label' => 'Urgent', 'required' => false])
            ->add('description', TextareaType::class, ['label' => 'Problème', 'empty_data' => '', 'attr' => ['rows' => 5]])
            ->add('clientPresent', CheckboxType::class, ['label' => 'Le client veut être présent à bord', 'required' => false])
            ->add('prenom', TextType::class, ['label' => 'Prénom', 'required' => false, 'empty_data' => ''])
            ->add('nom', TextType::class, ['label' => 'Nom ou société', 'empty_data' => ''])
            ->add('telephone', TelType::class, ['label' => 'Téléphone', 'required' => false, 'empty_data' => ''])
            ->add('email', EmailType::class, ['label' => 'Email', 'required' => false]);

        if ($options['avec_pieces']) {
            $builder->add('piecesAttendues', TextType::class, [
                'label' => 'Pièces attendues',
                'help' => "Laissez vide si vous avez tout. Sinon, le ticket reste de côté et l'équipe ne le voit pas.",
                'required' => false,
                'attr' => ['placeholder' => 'Turbine, courroie', 'maxlength' => 255],
            ]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Ticket::class, 'avec_pieces' => false]);
    }
}
