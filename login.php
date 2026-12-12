<?php
// =============================================
// login.php
// Authentification : CSRF, limitation des essais, liste blanche, redirection par rôle
// =============================================

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
session_start();
require_once 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: connexion.php');
    exit;
}

function defaultPageForRole(string $role): string
{
    return match (strtolower(trim($role))) {
        'admin'    => 'admin.php',
        'hotelier' => 'hotelier.php',
        default    => 'utilisateur.php',
    };
}

function sanitizeRedirectTarget(string $raw): ?string
{
    $target = trim($raw);
    if ($target === '') {
        return null;
    }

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

    $file = basename($parts['path'] ?? '');

    $allowedPages = [
        'admin.php',
        'admin_commissions.php',
        'admin-publier-offre.php',
        'admin-valider-vente.php',
        'ajouter-hotel.php',
        'confirmer-vente.php',
        'connexion.php',
        'create-offre.php',
        'hotelier.php',
        'hotels.php',
        'index.html',
        'index.php',
        'mes-reservations.php',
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

function loginErrorRedirect(string $code, ?string $safeRedirect): void
{
    $url = 'connexion.php?error=' . urlencode($code);
    if ($safeRedirect !== null) {
        $url .= '&redirect=' . urlencode($safeRedirect);
    }
    header('Location: ' . $url);
    exit;
}

$email        = trim((string) ($_POST['email'] ?? ''));
$password     = (string) ($_POST['password'] ?? '');
$safeRedirect = sanitizeRedirectTarget((string) ($_POST['redirect'] ?? $_GET['redirect'] ?? ''));

// 1. CSRF
$token = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token)) {
    loginErrorRedirect('csrf', $safeRedirect);
}

// 2. Limitation des essais : 5 échecs => blocage de 5 minutes (par session et par adresse IP)
$maxEchecs = 5;
$blocage   = 300;
$ip        = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
$cleIp     = 'login_' . md5($ip);
$tmpDir    = sys_get_temp_dir();
$fichierIp = $tmpDir . '/lavache_' . $cleIp . '.json';

$etat = ['n' => 0, 't' => 0];
if (is_file($fichierIp)) {
    $lu = json_decode((string) @file_get_contents($fichierIp), true);
    if (is_array($lu)) {
        $etat = $lu + $etat;
    }
}
if ($etat['t'] < time() - $blocage) {
    $etat = ['n' => 0, 't' => time()];
}
$etatSession = $_SESSION['login_echecs'] ?? ['n' => 0, 't' => time()];
if ($etatSession['t'] < time() - $blocage) {
    $etatSession = ['n' => 0, 't' => time()];
}
if ($etat['n'] >= $maxEchecs || $etatSession['n'] >= $maxEchecs) {
    loginErrorRedirect('invalid', $safeRedirect);
}

// 3. Champs
if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    loginErrorRedirect('empty', $safeRedirect);
}

// 4. Identifiants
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
    unset($_SESSION['login_echecs']);
    @unlink($fichierIp);

    $role = strtolower(trim((string) ($user['role'] ?? 'user')));

    $_SESSION['user_id']  = (int) $user['id'];
    $_SESSION['user_nom'] = (string) ($user['nom'] ?? $user['email']);
    $_SESSION['role']     = $role;

    if ($safeRedirect !== null && $safeRedirect !== '') {
        header('Location: ' . $safeRedirect);
        exit;
    }

    header('Location: ' . defaultPageForRole($role));
    exit;
}

// Échec : on compte
$etat['n']++;
$etat['t'] = time();
@file_put_contents($fichierIp, json_encode($etat), LOCK_EX);
$etatSession['n']++;
$_SESSION['login_echecs'] = $etatSession;

loginErrorRedirect('invalid', $safeRedirect);
