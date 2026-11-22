<?php
// =============================================
// logout.php
// Déconnexion sécurisée + retour sur utilisateur.php
// =============================================

session_start();

// 1. Vider toutes les variables de session en mémoire
$_SESSION = [];

// 2. Supprimer le cookie de session côté navigateur s'il est actif
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        [
            'expires'  => time() - 42000,
            'path'     => $params['path'] ?: '/',
            'domain'   => $params['domain'] ?: '',
            'secure'   => (bool) $params['secure'],
            'httponly' => (bool) $params['httponly'],
            'samesite' => $params['samesite'] ?: 'Lax',
        ]
    );
}

// 3. Détruire la session côté serveur
session_destroy();

// 4. Rediriger vers la liste publique des offres
header('Location: utilisateur.php');
exit;