<?php

namespace App\Command;

use App\Entity\Article;
use App\Repository\ArticleRepository;
use App\Service\Articles;
use App\Service\Galerie;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

#[AsCommand('app:articles:importer', "Reprend les articles de l'ancien site (donnees/articles.json)")]
class ImporterArticlesCommand
{
    public function __construct(
        private readonly ArticleRepository $depot,
        private readonly Articles $articles,
        private readonly Galerie $galerie,
        #[Autowire('%kernel.project_dir%/donnees')]
        private readonly string $donnees,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $ajoutes = 0;

        foreach (json_decode((string) file_get_contents($this->donnees.'/articles.json'), true, flags: \JSON_THROW_ON_ERROR) as $ligne) {
            // Relancer la commande n'écrase pas un article retouché dans l'admin
            if ($this->depot->findOneBy(['slug' => $ligne['slug']])) {
                continue;
            }

            $photo = $this->donnees.'/photos/'.$ligne['slug'].'.jpg';
            $this->articles->enregistrer((new Article())
                ->setSlug($ligne['slug'])->setTitre($ligne['titre'])->setCategorie($ligne['categorie'])
                ->setExtrait($ligne['extrait'])->setContenu($ligne['contenu'])
                ->setDatePublication(new \DateTimeImmutable($ligne['date'])), is_file($photo) ? $this->galerie->copier($photo) : null);
            ++$ajoutes;
        }

        $io->success(\sprintf('%d articles ajoutés.', $ajoutes));

        return Command::SUCCESS;
    }
}
