# Bombora SecOps

Lokální zabezpečení e-shopů Bombora – modul pro **Bombora Manager** (složka `bombora-secops`, repo `bombora-tech/bombora-secops`).

Nastavení: *Bombora → SecOps*. Vše je ve výchozím stavu zapnuté kromě vypnutí aplikačních hesel.

| Funkce | Co dělá |
|---|---|
| REST uživatelé | `/wp-json/wp/v2/users` a `/users/{id}` jen pro role s `edit_posts` (nepřihlášení a zákazníci 404) |
| Výčet autorů | `?author=N`, `/author/…` → 301 na `/`, bez sitemapy uživatelů, bez autora v oEmbed |
| Chyba přihlášení | jedna hláška pro špatný login i heslo |
| Ochrana přihlášení | 5 chyb / 15 min z jedné IP → blokace 30 min (nastavitelné) |
| Editor souborů | `DISALLOW_FILE_EDIT` |
| Verze | skrytý meta generator WordPressu a WPML |
| XML-RPC | vypnuté, bez `X-Pingback` |
| Hlavičky | nosniff, SAMEORIGIN, Referrer-Policy, Permissions-Policy (bez CSP) |
| .htaccess | zákaz `readme.html`, `license.txt`, `wp-config-sample.php`, `debug.log` |

## Proxy / CDN
Je-li web za Cloudflare nebo jinou proxy, ve `wp-config.php`:
```php
define( 'BOMBORA_SECOPS_IP_HEADER', 'HTTP_CF_CONNECTING_IP' );
```
Bez proxy nenastavovat – hlavičku by si útočník podvrhl.

## Vydání
Stejně jako ostatní moduly: zvýšit `Version` + `BOMBORA_SECOPS_VERSION`, doplnit `CHANGELOG.md`, push do `main` → GitHub Action vytvoří Release s `bombora-secops.zip` + `.sha256`.
