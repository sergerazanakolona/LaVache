<?php
// =============================================
// lavache-mail.php - Envoi d'email simple (mail() d'OVH), texte brut UTF-8.
// Expéditeur : noreply@lavache.app (domaine du site, pour SPF/anti-spam).
// =============================================

const LAVACHE_MAIL_FROM = 'noreply@lavache.app';

/** Vrai si le site tourne en local (XAMPP) : pas d'envoi réel. */
function lavacheEstLocal(): bool
{
    $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
    return $host === '' || strpos($host, 'localhost') === 0 || strpos($host, '127.0.0.1') === 0;
}

/** Envoie un email texte. Retourne true si le serveur l'a accepté. Jamais d'envoi en local. */
function lavacheEnvoyerMail(string $to, string $sujet, string $texte, ?string $replyTo = null): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL) || preg_match('/[\r\n]/', $to . $sujet)) {
        return false;
    }
    if (lavacheEstLocal()) {
        return false;
    }
    $headers = [
        'From: LaVache <' . LAVACHE_MAIL_FROM . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
        'X-Mailer: LaVache',
    ];
    if ($replyTo !== null && filter_var($replyTo, FILTER_VALIDATE_EMAIL) && !preg_match('/[\r\n]/', $replyTo)) {
        $headers[] = 'Reply-To: ' . $replyTo;
    }
    $sujetEnc = '=?UTF-8?B?' . base64_encode($sujet) . '?=';
    return @mail($to, $sujetEnc, $texte, implode("\r\n", $headers), '-f' . LAVACHE_MAIL_FROM);
}

/** Date longue française : « samedi 3 janvier 2027 ». */
function lavacheDateLongueFr(string $ymd): string
{
    $jours = ['dimanche','lundi','mardi','mercredi','jeudi','vendredi','samedi'];
    $mois = [1=>'janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'];
    $d = new DateTime($ymd, new DateTimeZone('Europe/Paris'));
    return $jours[(int) $d->format('w')] . ' ' . (int) $d->format('j') . ' ' . $mois[(int) $d->format('n')] . ' ' . $d->format('Y');
}

/** Adresse de base du site (https://lavache.app, ou http://localhost/lavache en local). */
function lavacheBaseUrl(): string
{
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'lavache.app';
    $dir = (strpos($host, 'lavache.app') !== false) ? '' : rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
    return $proto . '://' . $host . $dir;
}
