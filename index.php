<?php
// Front controller publik: / => beranda, /{slug} => halaman lain (/about, /produk, dst), /blog/{slug} => artikel.
// Halaman tetap digenerate ke public/home/index.html & public/pages/{slug}.html, lalu disajikan lewat URL tanpa ekstensi.
// URL lama (/index.php, /{slug}.php, /public/...) diarahkan 301 ke URL baru.

function servePublicHtml(string $file, string $dir): void {
    $html = (string)file_get_contents($file);

    // Tautan/asset relatif -> absolut, karena URL sekarang berada di root.
    $html = preg_replace_callback('/\b(href|src)="([^"]*)"/i', function ($m) use ($dir) {
        $u = $m[2];
        if ($u === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//|/|\#|\?)#i', $u)) return $m[0];
        $parts = [];
        foreach (explode('/', $dir . $u) as $seg) {
            if ($seg === '' || $seg === '.') continue;
            if ($seg === '..') { array_pop($parts); continue; }
            $parts[] = $seg;
        }
        return $m[1] . '="/' . implode('/', $parts) . (substr($u, -1) === '/' ? '/' : '') . '"';
    }, $html);

    // URL lama -> URL baru (tanpa ekstensi)
    $html = preg_replace('#(["\'(])/public/home/(?:index\.html)?(?=["\'\#?)])#', '$1/', $html);
    $html = preg_replace('#(["\'(])/public/pages/home\.html(?=["\'\#?)])#', '$1/', $html);
    $html = preg_replace('#(["\'(])/public/pages/([A-Za-z0-9_%.-]+)\.html(?=["\'\#?)])#', '$1/$2', $html);
    $html = preg_replace('#(["\'(])/public/blog/([A-Za-z0-9_%-]+)\.html(?=["\'\#?)])#', '$1/blog/$2', $html);
    // Tautan menu lama yang tersimpan sebagai /index.php atau /{slug}.php
    $html = preg_replace('#(["\'(])/index\.php(?=["\'\#?)])#', '$1/', $html);
    $html = preg_replace_callback('#(["\'(])/([A-Za-z0-9_-]+)\.php(?=["\'\#?)])#', function ($m) {
        return is_file(__DIR__ . '/' . $m[2] . '.php') ? $m[0] : $m[1] . '/' . $m[2];
    }, $html);

    // CSS/JS lokal diberi versi (waktu ubah file) agar browser & hosting tidak memakai versi lama.
    $html = preg_replace_callback('#\b(href|src)="(/public/[^"?\#]+\.(?:css|js))"#i', function ($m) {
        $mtime = @filemtime(__DIR__ . $m[2]);
        return $mtime ? $m[1] . '="' . $m[2] . '?v=' . $mtime . '"' : $m[0];
    }, $html);

    // Form "Hubungi Kami" (tombol .nav-cta) -> WhatsApp
    $tag = '<script src="/public/assets/contact-modal.js" defer></script>';
    $html = stripos($html, '</body>') !== false ? preg_replace('#</body>#i', $tag . '</body>', $html, 1) : $html . $tag;

    header('Content-Type: text/html; charset=UTF-8');
    echo $html;
    exit;
}

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/');
$query = (string)($_SERVER['QUERY_STRING'] ?? '');

function redirectPermanent(string $to, string $query): void {
    header('Location: ' . $to . ($query !== '' ? '?' . $query : ''), true, 301);
    exit;
}

// URL lama ber-ekstensi .php -> URL bersih
if ($path === '/index.php') redirectPermanent('/', $query);
if (preg_match('#^/([A-Za-z0-9_-]+)\.php$#', $path, $m)) {
    redirectPermanent($m[1] === 'home' ? '/' : '/' . $m[1], $query);
}
// Garis miring di akhir (/produk/, /blog/judul/) -> tanpa garis miring
if (preg_match('#^/((?:blog/)?[A-Za-z0-9_-]+)/$#', $path, $m)) redirectPermanent('/' . $m[1], $query);

// Artikel blog: /blog/{slug} -> public/blog/{slug}.html
if (preg_match('#^/blog/([A-Za-z0-9_-]+)$#', $path, $m) && is_file($f = __DIR__ . '/public/blog/' . $m[1] . '.html')) {
    servePublicHtml($f, '/public/blog/');
}

$slug = $path === '/' ? 'home' : (preg_match('#^/([A-Za-z0-9_-]+)$#', $path, $m) ? $m[1] : '');
if ($slug === 'home' && $path !== '/') redirectPermanent('/', $query);

if ($slug === 'home' && is_file(__DIR__ . '/public/home/index.html')) {
    servePublicHtml(__DIR__ . '/public/home/index.html', '/public/home/');
}
if ($slug !== '' && $slug !== 'home' && is_file($f = __DIR__ . '/public/pages/' . $slug . '.html')) {
    servePublicHtml($f, '/public/pages/');
}

http_response_code(404);
echo '<!DOCTYPE html><meta charset="utf-8"><title>404</title><body style="font-family:sans-serif;text-align:center;padding:80px"><h1>404</h1><p>Halaman tidak ditemukan. <a href="/">Kembali ke beranda</a></p>';
