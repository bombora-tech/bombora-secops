# Changelog

## [1.0.0] - 2026-12-19

### Přidáno
- Skrytí `/wp-json/wp/v2/users` a `/wp-json/wp/v2/users/{id}` pro nepřihlášené a zákazníky (vidí jen role s `edit_posts`). `/wp/v2/users/me` zůstává.
- Blokace výčtu autorů: `?author=N` a `/author/…` → 301 na hlavní stránku, sitemapa uživatelů vypnutá, autor odstraněn z oEmbed.
- Jednotná chyba přihlášení (neprozradí, zda login / e-mail existuje).
- Omezení pokusů o přihlášení z jedné IP (výchozí 5 pokusů / 15 min → blokace 30 min), platí pro wp-login.php i Můj účet; podpora `BOMBORA_SECOPS_IP_HEADER` za proxy.
- `DISALLOW_FILE_EDIT` (vypnutý editor souborů v administraci).
- Skrytí verze WordPressu a WPML (meta generator).
- Vypnutí XML-RPC, pingbacku a RSD odkazu.
- Bezpečnostní hlavičky na frontendu: `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`.
- Blok `Bombora SecOps` v `.htaccess` (Apache/LiteSpeed): zákaz `readme.html`, `license.txt`, `wp-config-sample.php`, `debug.log`. Při deaktivaci se odstraní.
- Volitelné vypnutí aplikačních hesel (výchozí vypnuto).
- Stránka *Bombora → SecOps*: živé testy (REST uživatelé, výčet autorů, readme.html), kontroly (editor souborů, debug, administrátoři, 2FA, neaktivní pluginy, .htaccess), odblokování IP a log blokací (IP zkrácená, 30 dní).
