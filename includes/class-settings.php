<?php
/**
 * Nastavení modulu (jedna volba v DB, výchozí hodnoty = zapnuto vše bezpečné).
 *
 * @package Bombora\SecOps
 */

namespace Bombora\SecOps;

defined( 'ABSPATH' ) || exit;

final class Settings {

	public const OPTION = 'bombora_secops';

	/** @var array<string,int>|null */
	private static ?array $cache = null;

	/**
	 * @return array<string,int>
	 */
	public static function defaults(): array {
		return array(
			'rest_users'     => 1, // Skrýt /wp-json/wp/v2/users nepřihlášeným a zákazníkům.
			'author_enum'    => 1, // Blokovat ?author=N, author sitemapu a autora v oEmbed.
			'login_errors'   => 1, // Jednotná chybová hláška při přihlášení (neprozradí, zda login existuje).
			'login_guard'    => 1, // Omezení pokusů o přihlášení z jedné IP.
			'guard_attempts' => 5, // Počet chybných pokusů …
			'guard_window'   => 15, // … během N minut …
			'guard_lockout'  => 30, // … vede k blokaci IP na N minut.
			'file_edit'      => 1, // DISALLOW_FILE_EDIT.
			'generators'     => 1, // Skrýt verzi WordPressu a WPML (meta generator).
			'xmlrpc'         => 1, // Vypnout XML-RPC a pingback.
			'headers'        => 1, // Bezpečnostní HTTP hlavičky na frontendu.
			'htaccess'       => 1, // Zakázat readme.html, license.txt, wp-config-sample.php, debug.log.
			'app_passwords'  => 0, // Vypnout aplikační hesla (jen pokud je nepoužívá žádná integrace).
		);
	}

	/**
	 * @return array<string,int>
	 */
	public static function all(): array {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? array_map( 'intval', $saved ) : array() );
		}
		return self::$cache;
	}

	public static function get( string $key ): int {
		$all = self::all();
		return (int) ( $all[ $key ] ?? 0 );
	}

	public static function enabled( string $key ): bool {
		return 1 === self::get( $key );
	}

	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * @param mixed $input
	 * @return array<string,int>
	 */
	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$out   = array();
		foreach ( self::defaults() as $key => $default ) {
			if ( in_array( $key, array( 'guard_attempts', 'guard_window', 'guard_lockout' ), true ) ) {
				$val         = isset( $input[ $key ] ) ? absint( $input[ $key ] ) : $default;
				$out[ $key ] = max( 1, min( 'guard_attempts' === $key ? 50 : 1440, $val ) );
			} else {
				$out[ $key ] = empty( $input[ $key ] ) ? 0 : 1;
			}
		}
		self::flush();
		return $out;
	}
}
