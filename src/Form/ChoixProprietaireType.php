<?php

namespace App\Form;

use App\Entity\Proprietaire;
use Doctrine\ORM\EntityRepository;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/** Un propriétaire déjà enregistré, ou un nouveau. Donne un tableau « connu » et « nouveau ». */
class ChoixProprietaireType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('connu', EntityType::class, [
                'label' => 'Propriétaire déjà enregistré',
                'class' => Proprietaire::class,
                'query_builder' => static fn (EntityRepository $depot) => $depot->createQueryBuilder('p')->orderBy('p.nomCompare', 'ASC'),
                'choice_label' => static fn (Proprietaire $p) => $p->getNom().($p->getTelephone() ? ', '.$p->getTelephone() : ''),
                'placeholder' => 'Nouveau propriétaire à créer ci-dessous',
                'required' => false,
                'attr' => ['data-controller' => 'liste-recherche', 'data-liste-recherche-invite-value' => 'Cherchez par nom ou téléphone'],
            ])
            ->add('nouveau', ProprietaireType::class, ['label' => false, 'required' => false, 'constraints' => [new Assert\Valid()]]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['constraints' => [new Assert\Callback(static function (?array $choix, ExecutionContextInterface $contexte): void {
            $message = match ([isset($choix['connu']), isset($choix['nouveau'])]) {
                [false, false] => "Choisissez un propriétaire, ou saisissez le nom d'un nouveau.",
                [true, true] => 'Choisissez un propriétaire dans la liste, ou créez-en un nouveau, mais pas les deux.',
                default => null,
            };

            if (null !== $message) {
                $contexte->buildViolation($message)->addViolation();
            }
        })]]);
    }

    /** @param array{connu: ?Proprietaire, nouveau: ?Proprietaire} $choix */
    public static function retenu(array $choix): Proprietaire
    {
        return $choix['connu'] ?? $choix['nouveau'];
    }
}
