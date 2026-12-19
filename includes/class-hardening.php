<?php
/**
 * Zpřísnění WordPressu: REST uživatelé, výčet autorů, chybové hlášky, verze, XML-RPC, hlavičky.
 *
 * @package Bombora\SecOps
 */

namespace Bombora\SecOps;

defined( 'ABSPATH' ) || exit;

final class Hardening {

	/** Kdo smí vidět seznam uživatelů v REST API (autoři obsahu a výš; zákazníci ne). */
	public const REST_USERS_CAP = 'edit_posts';

	public static function init(): void {
		if ( Settings::enabled( 'rest_users' ) ) {
			add_filter( 'rest_endpoints', array( __CLASS__, 'filter_rest_endpoints' ), 99 );
		}

		if ( Settings::enabled( 'author_enum' ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'block_author_enum' ), 0 );
			add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'drop_user_sitemap' ), 10, 2 );
			add_filter( 'oembed_response_data', array( __CLASS__, 'strip_oembed_author' ), 99 );
		}

		if ( Settings::enabled( 'login_errors' ) ) {
			// Po ověření hesla (20) a cookies (30), před blokací Login_Guard (99).
			add_filter( 'authenticate', array( __CLASS__, 'generic_login_error' ), 98 );
		}

		if ( Settings::enabled( 'generators' ) ) {
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
			add_action( 'wp_head', array( __CLASS__, 'remove_wpml_generator' ), 0 );
		}

		if ( Settings::enabled( 'xmlrpc' ) ) {
			add_filter( 'xmlrpc_enabled', '__return_false' );
			add_filter( 'xmlrpc_methods', '__return_empty_array', 99 );
			add_filter( 'wp_headers', array( __CLASS__, 'drop_pingback_header' ) );
			add_filter( 'pings_open', '__return_false', 99 );
			remove_action( 'wp_head', 'rsd_link' );
		}

		if ( Settings::enabled( 'headers' ) ) {
			add_action( 'send_headers', array( __CLASS__, 'security_headers' ) );
		}

		if ( Settings::enabled( 'app_passwords' ) ) {
			add_filter( 'wp_is_application_passwords_available', '__return_false' );
		}
	}

	/**
	 * Odstraní /wp/v2/users a /wp/v2/users/{id} pro každého, kdo nemá REST_USERS_CAP.
	 * /wp/v2/users/me zůstává (vrací jen přihlášeného uživatele, nepřihlášenému 401).
	 *
	 * @param array<string,mixed> $endpoints
	 * @return array<string,mixed>
	 */
	public static function filter_rest_endpoints( $endpoints ) {
		if ( ! is_array( $endpoints ) || current_user_can( self::REST_USERS_CAP ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( '/wp/v2/users' === $route || 1 === preg_match( '#^/wp/v2/users/\(\?P<id>#', $route ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}

	/**
	 * ?author=N a /author/slug/ → přesměrování na hlavní stránku (pro nepřihlášené).
	 */
	public static function block_author_enum(): void {
		if ( is_user_logged_in() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- jen čtení, nic neměníme.
		if ( isset( $_GET['author'] ) || is_author() ) {
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	}

	/**
	 * @param mixed  $provider
	 * @param string $name
	 * @return mixed
	 */
	public static function drop_user_sitemap( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	}

	/**
	 * @param array<string,mixed> $data
	 * @return array<string,mixed>
	 */
	public static function strip_oembed_author( $data ) {
		if ( is_array( $data ) ) {
			unset( $data['author_name'], $data['author_url'] );
		}
		return $data;
	}

	/**
	 * Neprozradí, zda uživatelské jméno / e-mail existuje.
	 *
	 * @param mixed $user
	 * @return mixed
	 */
	public static function generic_login_error( $user ) {
		if ( ! is_wp_error( $user ) ) {
			return $user;
		}
		$codes = array( 'invalid_username', 'invalid_email', 'incorrect_password' );
		if ( array_intersect( $codes, $user->get_error_codes() ) ) {
			return new \WP_Error(
				'bombora_invalid_login',
				__( '<strong>Chyba:</strong> Nesprávné přihlašovací údaje.', 'bombora-secops' )
			);
		}
		return $user;
	}

	public static function remove_wpml_generator(): void {
		if ( isset( $GLOBALS['sitepress'] ) && is_object( $GLOBALS['sitepress'] ) ) {
			remove_action( 'wp_head', array( $GLOBALS['sitepress'], 'meta_generator_tag' ) );
		}
	}

	/**
	 * @param array<string,string> $headers
	 * @return array<string,string>
	 */
	public static function drop_pingback_header( $headers ) {
		unset( $headers['X-Pingback'] );
		return $headers;
	}

	/**
	 * Hlavičky, které nic nerozbijí (bez CSP – ta by vyžadovala ladění pro Bricks, platební brány a pixely).
	 */
	public static function security_headers(): void {
		if ( headers_sent() || is_admin() ) {
			return;
		}
		$present = array_map(
			static fn( $h ) => strtolower( trim( strtok( $h, ':' ) ) ),
			headers_list()
		);
		$set     = array(
			'X-Content-Type-Options' => 'nosniff',
			'X-Frame-Options'        => 'SAMEORIGIN',
			'Referrer-Policy'        => 'strict-origin-when-cross-origin',
			'Permissions-Policy'     => 'camera=(), microphone=(), geolocation=(), usb=()',
		);
		foreach ( $set as $name => $value ) {
			if ( ! in_array( strtolower( $name ), $present, true ) ) {
				header( $name . ': ' . $value );
			}
		}
	}
}
