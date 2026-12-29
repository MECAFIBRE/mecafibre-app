#!/usr/bin/env bash
# Fabrique l'archive à déposer sur le serveur, à partir du dernier commit :
#     bash deploiement/preparer.sh
set -euo pipefail

RACINE="$(cd "$(dirname "$0")/.." && pwd)"
SORTIE="${1:-$RACINE/var/mecafibre-prod.tar.gz}"
TRAVAIL="$(mktemp -d)"
trap 'rm -rf "$TRAVAIL"' EXIT
SITE="$TRAVAIL/mecafibre-prod/site"

mkdir -p "$SITE" "$(dirname "$SORTIE")"
git -C "$RACINE" archive HEAD | tar -x -C "$SITE"
cd "$SITE"
mv deploiement/installer.sh ../installer.sh
export APP_ENV=prod APP_DEBUG=0 APP_SECRET=construction
composer install --no-dev --no-interaction --no-progress --optimize-autoloader --quiet
php bin/console asset-map:compile --quiet
rm -rf deploiement tests donnees/demo var .env.dev .env.test .gitignore .symfony.local.yaml .editorconfig AGENTS.md CLAUDE.md compose*.yaml phpunit.dist.xml bin/serveur.php bin/phpunit
# Les attributs propres à macOS gêneraient tar sous Linux
COPYFILE_DISABLE=1 tar -czf "$SORTIE" -C "$TRAVAIL" mecafibre-prod
echo "$SORTIE"
