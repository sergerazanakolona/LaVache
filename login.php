<?php
// =============================================
// login.php
// Authentification sécurisée, liste blanche et redirection par rôle
// =============================================

session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: connexion.php');
    exit;
}

/**
 * Retourne la page d'accueil par défaut selon le rôle de l'utilisateur.
 */
function defaultPageForRole(string $role): string
{
    return match (strtolower(trim($role))) {
        'admin'    => 'admin.php',
        'hotelier' => 'hotelier.php',
        default    => 'utilisateur.php',
    };
}

/**
 * Valide et nettoie le paramètre `redirect` afin d'autoriser uniquement
 * une destination locale interne figurant dans la liste blanche.
 */
function sanitizeRedirectTarget(string $raw): ?string
{
    $target = trim($raw);
    if ($target === '') {
        return null;
    }

    // Bloque les URL externes, doubles slashs (//evil.com), backslashes et retours à la ligne
    if (
        preg_match('#^(https?:)?//#i', $target) ||
        str_contains($target, '\\') ||
        preg_match('/[\r\n]/', $target)
    ) {
        return null;
    }

    $parts = parse_url($target);
    if ($parts === false) {
        return null;
    }

    $path = $parts['path'] ?? '';
    $file = basename($path);

    // Liste blanche calquée exactement sur les fichiers de votre dossier
    $allowedPages = [
        'admin.php',
        'admin_commissions.php',
        'admin-publier-offre.php',
        'ajouter-hotel.php',
        'confirmer-vente.php',
        'connexion.php',
        'create-offre.php',
        'hotelier.php',
        'hotels.php',
        'index.html',
        'index.php',
        'mes-reservations.php',
        'reserver.php',
        'utilisateur.html',
        'utilisateur.php',
    ];

    if (!in_array($file, $allowedPages, true)) {
        return null;
    }

    $safe = $file;
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $queryParams);
        if (!empty($queryParams)) {
            $safe .= '?' . http_build_query($queryParams);
        }
    }

    return $safe;
}

$email        = trim($_POST['email'] ?? '');
$password     = (string) ($_POST['password'] ?? '');
$redirectRaw  = (string) ($_POST['redirect'] ?? '');
$safeRedirect = sanitizeRedirectTarget($redirectRaw);

// Validation basique des champs soumis
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    $errUrl = 'connexion.php?erreur=1';
    if ($safeRedirect !== null) {
        $errUrl .= '&redirect=' . urlencode($safeRedirect);
    }
    header('Location: ' . $errUrl);
    exit;
}

// Requête préparée PDO (adaptez les noms de colonnes si votre table `users` diffère)
$stmt = $pdo->prepare("
    SELECT id, email, password, nom, role
    FROM users
    WHERE email = :email
    LIMIT 1
");
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if ($user && password_verify($password, (string) $user['password'])) {
    session_regenerate_id(true);

    $role = strtolower(trim((string) ($user['role'] ?? 'user')));

    $_SESSION['user_id']  = (int) $user['id'];
    $_SESSION['user_nom'] = (string) ($user['nom'] ?? $user['email']);
    $_SESSION['role']     = $role;

    // 1. Si une destination précise était demandée et autorisée, on y retourne
    if ($safeRedirect !== null && $safeRedirect !== '') {
        header('Location: ' . $safeRedirect);
        exit;
    }

    // 2. Sinon, redirection automatique selon le rôle
    header('Location: ' . defaultPageForRole($role));
    exit;
}

// Identifiants invalides
$errUrl = 'connexion.php?erreur=1';
if ($safeRedirect !== null) {
    $errUrl .= '&redirect=' . urlencode($safeRedirect);
}
header('Location: ' . $errUrl);
exit;