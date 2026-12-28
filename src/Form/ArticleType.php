<?php

namespace App\Form;

use App\Entity\Article;
use App\Service\Galerie;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ArticleType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('titre', TextType::class, ['label' => 'Titre', 'empty_data' => '', 'constraints' => [new Assert\Length(max: 200)], 'attr' => ['maxlength' => 200]])
            ->add('categorie', ChoiceType::class, ['label' => 'Catégorie', 'choices' => array_combine(Article::CATEGORIES, Article::CATEGORIES), 'placeholder' => 'Choisir', 'empty_data' => ''])
            ->add('datePublication', DateType::class, [
                'label' => 'Date de publication',
                'input' => 'datetime_immutable',
                'help' => "Avec une date future, l'article apparaît ce jour-là.",
                'constraints' => [new Assert\NotNull(message: 'Indiquez une date de publication.')],
                // Article::setDatePublication() refuse null : la contrainte affiche l'erreur à la place
                'setter' => static function (Article $article, ?\DateTimeImmutable $date): void {
                    if (null !== $date) {
                        $article->setDatePublication($date);
                    }
                },
            ])
            ->add('extrait', TextareaType::class, ['label' => 'Résumé affiché dans la liste', 'empty_data' => '', 'attr' => ['rows' => 3]])
            ->add('contenu', TextareaType::class, [
                'label' => 'Article',
                'empty_data' => '',
                'help' => 'Une ligne vide commence un paragraphe. « ## » en début de ligne fait un intertitre, « - » une liste.',
                'attr' => ['rows' => 18],
            ])
            ->add('fichierPhoto', FileType::class, [
                'label' => 'Photo',
                'mapped' => false,
                'required' => false,
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp', 'data-photos-target' => 'fichiers'],
                'constraints' => [Galerie::contrainte()],
            ])
            ->add('retirerPhoto', CheckboxType::class, ['label' => 'Retirer la photo actuelle', 'mapped' => false, 'required' => false])
            ->add('publie', CheckboxType::class, ['label' => 'Visible sur le site', 'required' => false]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => Article::class]);
    }
}
