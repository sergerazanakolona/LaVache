<?php
// =============================================
// auth.php - Sécurisation des pages
// L'administrateur ('admin') a accès à toutes les pages
// =============================================

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Retourne le chemin relatif sécurisé de la requête en cours (ex: reserver.php?offre_id=3).
 */
function getCurrentRelativeTarget(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $parts = parse_url($uri);
    $file = basename($parts['path'] ?? '');

    if ($file === '' || $file === 'connexion.php' || $file === 'login.php') {
        return '';
    }

    $target = $file;
    if (!empty($parts['query'])) {
        parse_str($parts['query'], $params);
        if (!empty($params)) {
            $target .= '?' . http_build_query($params);
        }
    }

    return $target;
}

/**
 * Vérifie si l'utilisateur courant est administrateur.
 */
function isAdmin(): bool
{
    return !empty($_SESSION['user_id'])
        && strtolower(trim((string) ($_SESSION['role'] ?? ''))) === 'admin';
}

/**
 * Exige qu'un utilisateur soit connecté ; sinon redirige vers connexion.php?redirect=...
 */
function requireLogin(): void
{
    if (empty($_SESSION['user_id'])) {
        $target = getCurrentRelativeTarget();
        $location = 'connexion.php';
        if ($target !== '') {
            $location .= '?redirect=' . urlencode($target);
        }
        header('Location: ' . $location);
        exit;
    }
}

/**
 * Exige que l'utilisateur connecté possède l'un des rôles autorisés.
 * L'administrateur ('admin') est toujours autorisé sur toutes les pages.
 */
function requireRoles(array $allowedRoles): void
{
    requireLogin();

    if (isAdmin()) {
        return;
    }

    $currentRole = strtolower(trim((string) ($_SESSION['role'] ?? '')));
    $normalizedAllowed = array_map(
        static fn($r) => strtolower(trim((string) $r)),
        $allowedRoles
    );

    if (!in_array($currentRole, $normalizedAllowed, true)) {
        if ($currentRole === 'hotelier') {
            header('Location: hotelier.php');
        } else {
            header('Location: utilisateur.php');
        }
        exit;
    }
}

/**
 * Exige un rôle précis (ex: requireRole('hotelier')), tout en laissant passer 'admin'.
 */
function requireRole(string $role): void
{
    requireRoles([$role]);
}