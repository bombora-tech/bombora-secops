<?php
/**
 * Blok „Bombora SecOps“ v kořenovém .htaccess (Apache / LiteSpeed): zakáže přístup k
 * readme.html, license.txt, wp-config-sample.php a debug.log. WordPress tyto soubory při
 * aktualizaci vytváří znovu, proto blokace místo mazání.
 *
 * @package Bombora\SecOps
 */

namespace Bombora\SecOps;

defined( 'ABSPATH' ) || exit;

final class Htaccess {

	public const MARKER = 'Bombora SecOps';

	public static function init(): void {
		// Po uložení nastavení zapsat/odstranit blok podle volby.
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'sync' ), 10, 0 );
		add_action( 'add_option_' . Settings::OPTION, array( __CLASS__, 'sync' ), 10, 0 );
	}

	/**
	 * @return string[]
	 */
	public static function rules(): array {
		return array(
			'<FilesMatch "^(readme\.html|license\.txt|wp-config-sample\.php|debug\.log)$">',
			'	<IfModule mod_authz_core.c>',
			'		Require all denied',
			'	</IfModule>',
			'	<IfModule !mod_authz_core.c>',
			'		Order allow,deny',
			'		Deny from all',
			'	</IfModule>',
			'</FilesMatch>',
		);
	}

	public static function supported(): bool {
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? strtolower( (string) $_SERVER['SERVER_SOFTWARE'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return str_contains( $server, 'apache' ) || str_contains( $server, 'litespeed' );
	}

	public static function path(): string {
		return ABSPATH . '.htaccess';
	}

	public static function writable(): bool {
		$file = self::path();
		return file_exists( $file ) ? wp_is_writable( $file ) : wp_is_writable( ABSPATH );
	}

	public static function present(): bool {
		$file = self::path();
		if ( ! is_readable( $file ) ) {
			return false;
		}
		return str_contains( (string) file_get_contents( $file ), '# BEGIN ' . self::MARKER ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public static function sync(): bool {
		Settings::flush();
		return Settings::enabled( 'htaccess' ) ? self::write( self::rules() ) : self::remove();
	}

	public static function remove(): bool {
		return self::present() ? self::write( array() ) : true;
	}

	/**
	 * @param string[] $lines
	 */
	private static function write( array $lines ): bool {
		if ( ! self::supported() || ! self::writable() ) {
			return false;
		}
		if ( ! function_exists( 'insert_with_markers' ) ) {
			require_once ABSPATH . 'wp-admin/includes/misc.php';
		}
		return (bool) insert_with_markers( self::path(), self::MARKER, $lines );
	}
}
