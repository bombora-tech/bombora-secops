<?php
/**
 * Ochrana přihlášení: po N chybných pokusech z jedné IP během X minut zablokuje IP na Y minut.
 * Platí pro wp-login.php i přihlášení v Můj účet (WooCommerce), protože obojí jde přes wp_signon().
 *
 * IP se bere z REMOTE_ADDR. Je-li web za proxy/CDN (Cloudflare apod.), nastavte ve wp-config.php:
 *   define( 'BOMBORA_SECOPS_IP_HEADER', 'HTTP_CF_CONNECTING_IP' );
 * Hlavičku z proxy nikdy nevěřte bez proxy – útočník by si ji podvrhl.
 *
 * @package Bombora\SecOps
 */

namespace Bombora\SecOps;

defined( 'ABSPATH' ) || exit;

final class Login_Guard {

	private const P_FAILS = 'bsec_lf_';
	private const P_LOCK  = 'bsec_ll_';

	public static function init(): void {
		if ( ! Settings::enabled( 'login_guard' ) ) {
			return;
		}
		add_filter( 'authenticate', array( __CLASS__, 'enforce_lock' ), 99 );
		add_action( 'wp_login_failed', array( __CLASS__, 'record_failure' ), 10, 1 );
		add_action( 'wp_login', array( __CLASS__, 'clear_on_success' ), 10, 0 );
	}

	public static function client_ip(): string {
		$header = defined( 'BOMBORA_SECOPS_IP_HEADER' ) ? (string) BOMBORA_SECOPS_IP_HEADER : '';
		$raw    = '';
		if ( '' !== $header && ! empty( $_SERVER[ $header ] ) ) {
			$raw = trim( explode( ',', (string) wp_unslash( $_SERVER[ $header ] ) )[0] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validováno níže.
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$raw = (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validováno níže.
		}
		return filter_var( $raw, FILTER_VALIDATE_IP ) ? $raw : '0.0.0.0';
	}

	private static function key( string $prefix, string $ip ): string {
		return $prefix . substr( hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ), 0, 32 );
	}

	public static function is_locked( string $ip ): bool {
		return false !== get_transient( self::key( self::P_LOCK, $ip ) );
	}

	/**
	 * Zablokovaná IP nedostane přihlášení ani se správným heslem.
	 *
	 * @param mixed $user
	 * @return mixed
	 */
	public static function enforce_lock( $user ) {
		$ip = self::client_ip();
		if ( ! self::is_locked( $ip ) ) {
			return $user;
		}
		$minutes = Settings::get( 'guard_lockout' );
		return new \WP_Error(
			'bombora_locked',
			sprintf(
				/* translators: %d: minutes */
				__( '<strong>Chyba:</strong> Příliš mnoho neúspěšných pokusů o přihlášení. Zkuste to znovu za %d minut.', 'bombora-secops' ),
				$minutes
			)
		);
	}

	/**
	 * @param string $username
	 */
	public static function record_failure( $username = '' ): void {
		$ip = self::client_ip();
		if ( self::is_locked( $ip ) ) {
			return;
		}
		$window   = Settings::get( 'guard_window' ) * MINUTE_IN_SECONDS;
		$key      = self::key( self::P_FAILS, $ip );
		$data     = get_transient( $key );
		$data     = is_array( $data ) ? $data : array( 'n' => 0, 's' => time() );
		$data['n']++;
		$remaining = max( 1, $window - ( time() - (int) $data['s'] ) );
		set_transient( $key, $data, $remaining );

		if ( $data['n'] >= Settings::get( 'guard_attempts' ) ) {
			set_transient( self::key( self::P_LOCK, $ip ), time(), Settings::get( 'guard_lockout' ) * MINUTE_IN_SECONDS );
			delete_transient( $key );
			Log::add( 'lockout', $ip, (string) $username );
		}
	}

	public static function clear_on_success(): void {
		delete_transient( self::key( self::P_FAILS, self::client_ip() ) );
	}

	public static function unlock( string $ip ): void {
		delete_transient( self::key( self::P_LOCK, $ip ) );
		delete_transient( self::key( self::P_FAILS, $ip ) );
	}
}
