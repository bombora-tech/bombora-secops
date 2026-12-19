<?php
/**
 * Plugin Name:       Bombora SecOps
 * Plugin URI:        https://github.com/bombora-tech/bombora-secops
 * Description:       Lokální zabezpečení e-shopů Bombora: skrytí seznamu uživatelů v REST API, blokace výčtu autorů, ochrana přihlášení proti hádání hesel, vypnutí editoru souborů, skrytí verzí, vypnutí XML-RPC, bezpečnostní hlavičky a blokace výchozích souborů WordPressu v .htaccess.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * Author:            Bombora group s.r.o.
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bombora-secops
 * Domain Path:       /languages
 * Update URI:        https://github.com/bombora-tech/bombora-secops
 *
 * @package Bombora\SecOps
 */

defined( 'ABSPATH' ) || exit;

if ( defined( 'BOMBORA_SECOPS_VERSION' ) ) {
	return;
}

define( 'BOMBORA_SECOPS_VERSION', '1.0.0' );
define( 'BOMBORA_SECOPS_FILE', __FILE__ );
define( 'BOMBORA_SECOPS_DIR', plugin_dir_path( __FILE__ ) );
define( 'BOMBORA_SECOPS_BASENAME', plugin_basename( __FILE__ ) );

require_once BOMBORA_SECOPS_DIR . 'includes/class-settings.php';
require_once BOMBORA_SECOPS_DIR . 'includes/class-log.php';
require_once BOMBORA_SECOPS_DIR . 'includes/class-hardening.php';
require_once BOMBORA_SECOPS_DIR . 'includes/class-login-guard.php';
require_once BOMBORA_SECOPS_DIR . 'includes/class-htaccess.php';

// Editor souborů se musí vypnout co nejdřív – dřív, než WordPress poprvé ověřuje oprávnění.
if ( Bombora\SecOps\Settings::enabled( 'file_edit' ) && ! defined( 'DISALLOW_FILE_EDIT' ) ) {
	define( 'DISALLOW_FILE_EDIT', true );
}

Bombora\SecOps\Hardening::init();
Bombora\SecOps\Login_Guard::init();
Bombora\SecOps\Htaccess::init();

if ( is_admin() ) {
	require_once BOMBORA_SECOPS_DIR . 'includes/class-admin.php';
	Bombora\SecOps\Admin::init();
}

register_activation_hook( __FILE__, array( 'Bombora\SecOps\Htaccess', 'sync' ) );
register_deactivation_hook( __FILE__, array( 'Bombora\SecOps\Htaccess', 'remove' ) );
