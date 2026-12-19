<?php
/**
 * Krátký bezpečnostní log (posledních 100 událostí, max. 30 dní). IP se ukládá zkráceně (GDPR).
 *
 * @package Bombora\SecOps
 */

namespace Bombora\SecOps;

defined( 'ABSPATH' ) || exit;

final class Log {

	public const OPTION = 'bombora_secops_log';
	private const MAX   = 100;
	private const TTL   = 30 * DAY_IN_SECONDS;

	public static function add( string $type, string $ip, string $detail = '' ): void {
		$log   = self::all();
		$log[] = array(
			't' => time(),
			'e' => $type,
			'i' => self::mask_ip( $ip ),
			'd' => mb_substr( sanitize_text_field( $detail ), 0, 60 ),
		);
		$cut = time() - self::TTL;
		$log = array_values( array_filter( $log, static fn( $row ) => (int) $row['t'] >= $cut ) );
		$log = array_slice( $log, -self::MAX );
		update_option( self::OPTION, $log, false );
	}

	/**
	 * @return array<int,array{t:int,e:string,i:string,d:string}>
	 */
	public static function all(): array {
		$log = get_option( self::OPTION, array() );
		return is_array( $log ) ? $log : array();
	}

	public static function mask_ip( string $ip ): string {
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			return preg_replace( '/\.\d+$/', '.x', $ip );
		}
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$parts = explode( ':', $ip );
			return implode( ':', array_slice( $parts, 0, 3 ) ) . ':…';
		}
		return '?';
	}
}
