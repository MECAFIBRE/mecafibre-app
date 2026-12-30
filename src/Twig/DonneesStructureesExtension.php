<?php

namespace App\Twig;

use App\Entity\Article;
use App\Entity\Bateau;
use App\Entity\Piece;
use Symfony\Component\Asset\Packages;
use Symfony\Component\HttpFoundation\UrlHelper;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Attribute\AsTwigFunction;

/** Données schema.org : elles permettent à Google d'afficher les prix, les horaires et le fil d'Ariane. */
class DonneesStructureesExtension
{
    public function __construct(
        private readonly UrlGeneratorInterface $routes,
        private readonly UrlHelper $adresses,
        private readonly Packages $fichiers,
    ) {
    }

    #[AsTwigFunction('entreprise_structuree', isSafe: ['html'])]
    public function entreprise(): string
    {
        return $this->balise([
            '@type' => 'LocalBusiness',
            '@id' => $this->accueil().'#atelier',
            'name' => 'MECAFIBRE',
            'description' => "Réparation et maintenance navale : mécanique, électronique, composite et hydraulique.",
            'url' => $this->accueil(),
            'telephone' => '+33672858360',
            'email' => 'contact@mecafibre.com',
            'logo' => $this->fichier('images/logo.png'),
            'image' => $this->fichier('images/partage.jpg'),
            'address' => [
                '@type' => 'PostalAddress',
                'streetAddress' => '8 rue des Orangers',
                'postalCode' => '64700',
                'addressLocality' => 'Hendaye',
                'addressCountry' => 'FR',
            ],
            'geo' => [
                '@type' => 'GeoCoordinates',
                'latitude' => 43.3679,
                'longitude' => -1.7812,
            ],
            'hasMap' => 'https://www.google.com/maps/dir/?api=1&destination=8+rue+des+Orangers+64700+Hendaye',
            'openingHoursSpecification' => [
                '@type' => 'OpeningHoursSpecification',
                'dayOfWeek' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'],
                'opens' => '08:00',
                'closes' => '18:00',
            ],
            'areaServed' => ['Hendaye', 'Hondarribia', 'Saint-Jean-de-Luz', 'Anglet', 'Bayonne', 'Capbreton', 'Arcachon', 'Royan', 'La Rochelle'],
        ]);
    }

    #[AsTwigFunction('bateau_structure', isSafe: ['html'])]
    public function bateau(Bateau $bateau): string
    {
        return $this->produit([
            'name' => $bateau->getNom(),
            'category' => $bateau->getType(),
            'description' => $bateau->getDescription(),
            'image' => $this->photos('bateaux', $bateau->getPhotos()),
        ], $bateau->getPrix(), !$bateau->isVendu(), 'UsedCondition', $this->routes->generate('bateaux_fiche', ['slug' => $bateau->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    #[AsTwigFunction('piece_structuree', isSafe: ['html'])]
    public function piece(Piece $piece): string
    {
        return $this->produit([
            'name' => $piece->getNom(),
            'category' => $piece->getCategorie(),
            'description' => $piece->getDescription(),
            'mpn' => $piece->getReference(),
            'image' => $this->photos('pieces', $piece->getPhotos()),
        ], $piece->getPrix(), $piece->isDisponible(), 'Neuf' === $piece->getEtat() ? 'NewCondition' : 'UsedCondition', $this->routes->generate('pieces_fiche', ['slug' => $piece->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL));
    }

    #[AsTwigFunction('article_structure', isSafe: ['html'])]
    public function article(Article $article): string
    {
        return $this->balise([
            '@type' => 'BlogPosting',
            'headline' => $article->getTitre(),
            'description' => $article->getExtrait(),
            'datePublished' => $article->getDatePublication()->format('Y-m-d'),
            'image' => $this->fichier(null === $article->getPhoto() ? 'images/partage.jpg' : '/photos/articles/'.$article->getPhoto()),
            'author' => ['@type' => 'Organization', 'name' => 'MECAFIBRE', 'url' => $this->accueil()],
            'publisher' => ['@id' => $this->accueil().'#atelier'],
            'mainEntityOfPage' => $this->routes->generate('actualites_article', ['slug' => $article->getSlug()], UrlGeneratorInterface::ABSOLUTE_URL),
        ]);
    }

    /** @param array<string, string> $etapes Libellé de chaque page après l'accueil, par chemin. */
    #[AsTwigFunction('fil_structure', isSafe: ['html'])]
    public function fil(array $etapes): string
    {
        $elements = [];

        foreach (['/' => 'Accueil'] + $etapes as $chemin => $libelle) {
            $elements[] = ['@type' => 'ListItem', 'position' => \count($elements) + 1, 'name' => $libelle, 'item' => $this->adresses->getAbsoluteUrl($chemin)];
        }

        return $this->balise(['@type' => 'BreadcrumbList', 'itemListElement' => $elements]);
    }

    /**
     * Google refuse un produit sans prix : une pièce « prix sur demande » n'a donc pas de données.
     *
     * @param array<string, mixed> $produit
     */
    private function produit(array $produit, ?int $prix, bool $disponible, string $etat, string $adresse): string
    {
        if (null === $prix) {
            return '';
        }

        return $this->balise(['@type' => 'Product'] + $produit + ['offers' => [
            '@type' => 'Offer',
            'price' => $prix,
            'priceCurrency' => 'EUR',
            'availability' => 'https://schema.org/'.($disponible ? 'InStock' : 'SoldOut'),
            'itemCondition' => 'https://schema.org/'.$etat,
            'url' => $adresse,
            'seller' => ['@id' => $this->accueil().'#atelier'],
        ]]);
    }

    /**
     * @param iterable<\App\Entity\PhotoBateau|\App\Entity\PhotoPiece> $photos
     *
     * @return list<string>
     */
    private function photos(string $dossier, iterable $photos): array
    {
        $adresses = [];

        foreach ($photos as $photo) {
            $adresses[] = $this->fichier("/photos/$dossier/".$photo->getFichier());
        }

        return $adresses;
    }

    private function fichier(string $chemin): string
    {
        return $this->adresses->getAbsoluteUrl($this->fichiers->getUrl($chemin));
    }

    private function accueil(): string
    {
        return $this->routes->generate('accueil', [], UrlGeneratorInterface::ABSOLUTE_URL);
    }

    /** @param array<string, mixed> $donnees */
    private function balise(array $donnees): string
    {
        $donnees = ['@context' => 'https://schema.org'] + array_filter($donnees, static fn (mixed $valeur) => null !== $valeur && [] !== $valeur);

        // JSON_HEX_TAG empêche un texte saisi dans l'admin de refermer la balise
        return '<script type="application/ld+json">'.json_encode($donnees, \JSON_HEX_TAG | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR).'</script>';
    }
}
