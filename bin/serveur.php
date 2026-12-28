<?php

/*
 * Routeur pour essayer le site sans nginx (développement seulement) :
 *     php -S 0.0.0.0:8000 -t public bin/serveur.php
 */

$chemin = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], \PHP_URL_PATH));

// Fichier existant (photo, CSS) : PHP l'envoie tel quel, sans jamais l'exécuter
if (is_file($_SERVER['DOCUMENT_ROOT'].$chemin) && 'php' !== strtolower(pathinfo($chemin, \PATHINFO_EXTENSION))) {
    return false;
}

$_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $_SERVER['DOCUMENT_ROOT'].'/index.php';

require $_SERVER['SCRIPT_FILENAME'];
