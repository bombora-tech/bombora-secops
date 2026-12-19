<?php
/**
 * Odinstalace: smaže nastavení, log a blok v .htaccess.
 *
 * @package Bombora\SecOps
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'bombora_secops' );
delete_option( 'bombora_secops_log' );
delete_transient( 'bombora_secops_tests' );

$bsec_htaccess = ABSPATH . '.htaccess';
if ( is_writable( $bsec_htaccess ) ) {
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	insert_with_markers( $bsec_htaccess, 'Bombora SecOps', array() );
}
