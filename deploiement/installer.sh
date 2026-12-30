#!/usr/bin/env bash
# Installe ou met à jour mecafibre.com sur un VPS Ubuntu ou Debian avec Nginx.
#     sudo bash mecafibre-prod/installer.sh
# Relancer le script met le site à jour sans toucher à la base, aux photos ni aux réglages.
set -euo pipefail

DOMAINE=mecafibre.com
COURRIEL=contact@mecafibre.com
APP=/var/www/mecafibre-app
BASE=/var/lib/mecafibre
SAUVEGARDES=/var/backups/mecafibre
COMPTE=mecafibre
VHOST=/etc/nginx/sites-available/$DOMAINE
LIEN=/etc/nginx/sites-enabled/$DOMAINE
CERTIFICAT=/etc/letsencrypt/live/$DOMAINE
SOURCE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/site"

stop() { echo; echo "ERREUR : $*" >&2; exit 1; }
etape() { echo; echo "== $*"; }
console() { (cd "$APP" && sudo -u "$COMPTE" "php$V" bin/console "$@"); }

[ "$(id -u)" -eq 0 ] || stop "lance le script avec sudo."
[ -f "$SOURCE/public/index.php" ] || stop "le dossier « site » manque à côté du script."
command -v nginx >/dev/null || stop "Nginx n'est pas installé sur ce serveur."
nginx -t 2>/dev/null || stop "la config Nginx actuelle a déjà une erreur : lance « sudo nginx -t »."
AUTRE="$(grep -RlE "server_name[^;]*[[:space:]]$DOMAINE([[:space:];]|$)" /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | grep -vx "$LIEN" || true)"
[ -z "$AUTRE" ] || stop "$DOMAINE est aussi configuré ici, retire-le d'abord : $AUTRE"
[ ! -e "$APP" ] || [ -f "$APP/.env.local" ] || stop "$APP existe déjà et ne vient pas de ce script."

PREMIERE=oui; [ ! -f "$APP/.env.local" ] || PREMIERE=non
V=""
for version in 8.4 8.5; do [ -n "$V" ] || [ ! -x "/usr/sbin/php-fpm$version" ] || V=$version; done

echo "Site       : $DOMAINE dans $APP"
echo "Opération  : $([ $PREMIERE = oui ] && echo 'première installation' || echo 'mise à jour')"
echo "PHP        : ${V:-8.4, à installer à côté de la version actuelle}"
echo "Tes autres sites gardent leur PHP et leur config Nginx."
read -r -p "On y va ? (o/N) " reponse
[[ "$reponse" =~ ^[oOyY]$ ]] || stop "annulé, rien n'a été modifié."

etape "PHP"
export DEBIAN_FRONTEND=noninteractive NEEDRESTART_SUSPEND=1
# Installer un PHP plus récent changerait la commande « php » que tes autres sites utilisent peut-être en cron
PHP_ACTUEL="$(readlink -f /usr/bin/php 2>/dev/null || true)"
apt-get update -qq || echo "Un dépôt apt ne répond pas, on continue."
if [ -z "$V" ]; then
    if ! apt-cache show php8.4-fpm >/dev/null 2>&1; then
        apt-get install -y -qq software-properties-common >/dev/null
        add-apt-repository -y ppa:ondrej/php >/dev/null
        apt-get update -qq
    fi
    V=8.4
fi
apt-get install -y -qq --no-install-recommends "php$V-fpm" "php$V-cli" "php$V-xml" "php$V-mbstring" "php$V-intl" "php$V-sqlite3" "php$V-curl" "php$V-zip" sqlite3 rsync >/dev/null || stop "l'installation de PHP $V a échoué."
if [ -n "$PHP_ACTUEL" ] && [ -x "$PHP_ACTUEL" ]; then update-alternatives --set php "$PHP_ACTUEL" >/dev/null 2>&1 || true; fi
"php$V" -r 'exit(PHP_VERSION_ID >= 80401 ? 0 : 1);' || stop "il faut PHP 8.4.1 au minimum : lance « sudo apt upgrade »."
echo "$("php$V" -r 'echo PHP_VERSION;') pour ce site, « php » reste $(php -r 'echo PHP_VERSION;' 2>/dev/null || echo absent)."

etape "Fichiers"
# Un compte à part : une faille de ce site ne donnerait pas accès aux fichiers des autres
id "$COMPTE" >/dev/null 2>&1 || useradd --system --home-dir "$BASE" --shell /usr/sbin/nologin "$COMPTE"
install -d -o "$COMPTE" -g "$COMPTE" -m 700 "$BASE"
install -d -m 700 "$SAUVEGARDES"
[ ! -f "$BASE/mecafibre.db" ] || sqlite3 "$BASE/mecafibre.db" ".backup '$SAUVEGARDES/avant-mise-a-jour.db'"
mkdir -p "$APP"
rsync -a --delete --exclude=/.env.local --exclude=/var --exclude=/public/photos --exclude=/photos-clients "$SOURCE/" "$APP/"
chown -R root:root "$APP"
chmod -R u=rwX,go=rX "$APP"
if [ $PREMIERE = oui ]; then
    cat > "$APP/.env.local" <<EOF
APP_ENV=prod
APP_SECRET=$(openssl rand -hex 32)
DATABASE_URL="sqlite:///$BASE/mecafibre.db"
DEFAULT_URI=https://$DOMAINE
# Emails. Avec Gmail : MAILER_DSN="smtp://contact%40mecafibre.com:MOT_DE_PASSE_APPLICATION@smtp.gmail.com:587"
MAILER_DSN=null://null
EOF
fi
chown root:"$COMPTE" "$APP/.env.local"
chmod 640 "$APP/.env.local"
mkdir -p "$APP/var" "$APP/public/photos" "$APP/photos-clients"
chown -R "$COMPTE:$COMPTE" "$APP/var" "$APP/public/photos" "$APP/photos-clients"
chmod 750 "$APP/var"
chmod 700 "$APP/photos-clients"

etape "Base de données"
rm -rf "$APP/var/cache"
console cache:clear --quiet
console doctrine:migrations:migrate --no-interaction --allow-no-migration --quiet
[ $PREMIERE = non ] || console app:articles:importer
echo "La base est à jour."

etape "PHP-FPM"
POOL=/etc/php/$V/fpm/pool.d/mecafibre.conf
cat > "$POOL" <<EOF
[mecafibre]
user = $COMPTE
group = $COMPTE
listen = /run/php/mecafibre.sock
listen.owner = www-data
listen.group = www-data
pm = ondemand
pm.max_children = 8
pm.process_idle_timeout = 30s
catch_workers_output = yes
php_admin_value[upload_max_filesize] = 10M
php_admin_value[post_max_size] = 64M
php_admin_value[max_file_uploads] = 20
php_admin_value[memory_limit] = 256M
php_admin_flag[expose_php] = off
EOF
"php-fpm$V" -t 2>/dev/null || { rm -f "$POOL"; stop "PHP-FPM refuse la config, je l'ai retirée."; }
systemctl enable --quiet "php$V-fpm" || true
systemctl reload-or-restart "php$V-fpm" || stop "PHP-FPM ne redémarre pas : lance « sudo systemctl status php$V-fpm »."

etape "Nginx"
if grep -qs "mecafibre.sock" "$VHOST"; then
    echo "Déjà configuré, je n'y touche pas."
else
    ANCIEN=""
    if [ -e "$VHOST" ]; then ANCIEN="$SAUVEGARDES/nginx-avant-symfony.conf"; cp -L "$VHOST" "$ANCIEN"; fi
    LIEN_AVANT=non; [ ! -e "$LIEN" ] || LIEN_AVANT=oui

    if [ -f "$CERTIFICAT/fullchain.pem" ]; then
        ECOUTE="listen 443 ssl;
    ssl_certificate $CERTIFICAT/fullchain.pem;
    ssl_certificate_key $CERTIFICAT/privkey.pem;"
        [ ! -f /etc/letsencrypt/options-ssl-nginx.conf ] || ECOUTE="$ECOUTE
    include /etc/letsencrypt/options-ssl-nginx.conf;"
        [ ! -f /etc/letsencrypt/ssl-dhparams.pem ] || ECOUTE="$ECOUTE
    ssl_dhparam /etc/letsencrypt/ssl-dhparams.pem;"
        REDIRECTIONS="server {
    listen 80;
    server_name $DOMAINE www.$DOMAINE;
    return 301 https://$DOMAINE\$request_uri;
}

server {
    server_name www.$DOMAINE;
    $ECOUTE
    return 301 https://$DOMAINE\$request_uri;
}
"
        NOMS="$DOMAINE"
    else
        ECOUTE="listen 80;"; REDIRECTIONS=""; NOMS="$DOMAINE www.$DOMAINE"
    fi

    cat > "$VHOST" <<EOF
$REDIRECTIONS
server {
    server_name $NOMS;
    $ECOUTE
    root $APP/public;
    client_max_body_size 64m;

    # Site caché aux moteurs de recherche : retire cette ligne à l'ouverture
    add_header X-Robots-Tag "noindex, nofollow" always;

    location ~ /\.(?!well-known) { return 404; }

    location ^~ /assets/ { try_files \$uri =404; expires 1y; }
    location ^~ /photos/ { try_files \$uri =404; expires 30d; }
    location / { try_files \$uri /index.php\$is_args\$args; }

    location = /index.php {
        internal;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME \$realpath_root/index.php;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        fastcgi_pass unix:/run/php/mecafibre.sock;
        # Les en-têtes de Symfony dépassent la taille par défaut
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }
    location ~ \.php\$ { return 404; }
}
EOF
    [ -e "$LIEN" ] || ln -s "$VHOST" "$LIEN"

    revenir() {
        if [ -n "$ANCIEN" ]; then cp "$ANCIEN" "$VHOST"; else rm -f "$VHOST"; fi
        [ $LIEN_AVANT = oui ] || rm -f "$LIEN"
        nginx -t 2>/dev/null && systemctl reload nginx
        stop "$1 L'ancienne config Nginx est remise en place."
    }

    nginx -t 2>/dev/null || { nginx -t || true; revenir "Nginx refuse la nouvelle config."; }
    systemctl reload nginx
fi

etape "Vérification"
sleep 2
if [ -f "$CERTIFICAT/fullchain.pem" ]; then URL="https://$DOMAINE"; PORT=443; else URL="http://$DOMAINE"; PORT=80; fi
for page in / /pieces /contact /sitemap.xml /admin/connexion; do
    code="$(curl -sk --noproxy "$DOMAINE" -o /dev/null -m 20 -w '%{http_code}' --resolve "$DOMAINE:$PORT:127.0.0.1" "$URL$page" || true)"
    echo "$page : $code"
    if [ "$code" != 200 ]; then
        tail -n 5 "/var/log/php$V-fpm.log" 2>/dev/null || true
        if declare -F revenir >/dev/null; then revenir "La page $page ne répond pas."; else stop "La page $page ne répond pas."; fi
    fi
done

cat > /etc/cron.daily/mecafibre <<EOF
#!/bin/sh
# Sauvegarde de chaque nuit, gardée 14 jours
set -e
umask 077
sqlite3 $BASE/mecafibre.db ".backup '$SAUVEGARDES/base-\$(date +%F).db'"
tar -czf $SAUVEGARDES/photos.tar.gz -C $APP public/photos photos-clients
find $SAUVEGARDES -name 'base-*.db' -mtime +14 -delete
# Coordonnées des anciens propriétaires, après le délai réglé dans l'admin
cd $APP && sudo -u $COMPTE php$V bin/console app:proprietaires:effacer-anciens --quiet
EOF
chmod 755 /etc/cron.daily/mecafibre

if [ $PREMIERE = oui ]; then
    etape "Compte administrateur"
    while :; do
        read -r -p "Email (vide pour le créer plus tard) : " email
        [ -n "$email" ] || break
        read -r -p "Prénom et nom : " nom
        console app:utilisateur:creer "$email" "$nom" && break
    done
fi

if grep -q '^MAILER_DSN=null' "$APP/.env.local"; then
    etape "Emails"
    echo "Sans réglage, aucun message ne part. Il faut un mot de passe d'application Google (16 lettres)"
    echo "pour $COURRIEL, à créer sur https://myaccount.google.com/apppasswords"
    while :; do
        read -r -s -p "Mot de passe d'application (vide pour plus tard, rien ne s'affiche) : " secret || true; echo
        secret="$(tr -d '[:space:]' <<<"$secret")"
        [ -n "$secret" ] || break
        [[ "$secret" =~ ^[A-Za-z]{16}$ ]] || { echo "Il doit faire 16 lettres. Ce n'est pas le mot de passe habituel du compte."; continue; }
        cp -p "$APP/.env.local" "$APP/.env.local.avant"
        sed -i "s|^MAILER_DSN=.*|MAILER_DSN=\"smtp://${COURRIEL/@/%40}:$secret@smtp.gmail.com:587\"|" "$APP/.env.local"
        if console mailer:test "$COURRIEL" --from="$COURRIEL" --subject="Test du site $DOMAINE" --body="Les emails du site fonctionnent." >/dev/null 2>&1; then
            rm -f "$APP/.env.local.avant"
            echo "Message de test envoyé à $COURRIEL : vérifie qu'il est arrivé."
            break
        fi
        mv "$APP/.env.local.avant" "$APP/.env.local"
        echo "Google a refusé la connexion, je n'ai rien gardé."
    done
    unset secret
fi

if grep -qs 'X-Robots-Tag' "$VHOST"; then
    etape "Google"
    echo "Le site est caché aux moteurs de recherche. Complète d'abord les mentions légales."
    read -r -p "L'ouvrir à Google maintenant ? (o/N) " reponse || true
    if [[ "$reponse" =~ ^[oOyY]$ ]]; then
        cp "$VHOST" "$SAUVEGARDES/nginx-avant-ouverture.conf"
        sed -i '/X-Robots-Tag/d; /Site caché aux moteurs/d' "$VHOST"
        if nginx -t 2>/dev/null; then
            systemctl reload nginx
            echo "C'est ouvert. Déclare $URL/sitemap.xml dans Google Search Console."
        else
            cp "$SAUVEGARDES/nginx-avant-ouverture.conf" "$VHOST"
            echo "Nginx refuse le changement, le site reste caché."
        fi
    fi
fi

echo
echo "C'est en ligne : $URL"
echo "Admin : $URL/admin"
[ "$PORT" = 443 ] || echo "Ajoute le HTTPS : sudo certbot --nginx -d $DOMAINE -d www.$DOMAINE --redirect"
