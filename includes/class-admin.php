<?php
/**
 * Administrace: Bombora → SecOps (nastavení, živé testy zabezpečení, log blokací).
 *
 * @package Bombora\SecOps
 */

namespace Bombora\SecOps;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public const PAGE  = 'bombora-secops';
	private const CAP  = 'manage_options';
	private const TEST = 'bombora_secops_tests';

	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 20 );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_bombora_secops_unlock', array( __CLASS__, 'handle_unlock' ) );
		add_action( 'admin_post_bombora_secops_retest', array( __CLASS__, 'handle_retest' ) );
		add_filter( 'plugin_action_links_' . BOMBORA_SECOPS_BASENAME, array( __CLASS__, 'action_link' ) );
	}

	public static function menu(): void {
		$parent = isset( $GLOBALS['admin_page_hooks']['bombora'] ) ? 'bombora' : 'options-general.php';
		add_submenu_page( $parent, 'Bombora SecOps', 'SecOps', self::CAP, self::PAGE, array( __CLASS__, 'render' ) );
	}

	public static function register(): void {
		register_setting(
			self::PAGE,
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	/**
	 * @param string[] $links
	 * @return string[]
	 */
	public static function action_link( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Nastavení', 'bombora-secops' ) . '</a>' );
		return $links;
	}

	private static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	/* ---------------------------------------------------------------- Akce */

	public static function handle_unlock(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Nedostatečná oprávnění.', 'bombora-secops' ), 403 );
		}
		check_admin_referer( 'bombora_secops_unlock' );
		$ip = isset( $_POST['ip'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['ip'] ) ) ) : '';
		$ok = (bool) filter_var( $ip, FILTER_VALIDATE_IP );
		if ( $ok ) {
			Login_Guard::unlock( $ip );
			Log::add( 'unlock', $ip, wp_get_current_user()->user_login );
		}
		wp_safe_redirect( self::url( array( 'bsec_msg' => $ok ? 'unlocked' : 'badip' ) ) );
		exit;
	}

	public static function handle_retest(): void {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'Nedostatečná oprávnění.', 'bombora-secops' ), 403 );
		}
		check_admin_referer( 'bombora_secops_retest' );
		delete_transient( self::TEST );
		wp_safe_redirect( self::url() );
		exit;
	}

	/* --------------------------------------------------------------- Testy */

	/**
	 * Živé testy zvenku (požadavek bez cookies = jako anonymní návštěvník). Výsledek se drží 10 minut.
	 *
	 * @return array<string,array{ok:?bool,label:string,info:string}>
	 */
	private static function tests(): array {
		$cached = get_transient( self::TEST );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$args = array(
			'timeout'     => 8,
			'redirection' => 0,
			'cookies'     => array(),
			'headers'     => array( 'Cache-Control' => 'no-cache' ),
			'sslverify'   => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		);

		$out = array();

		$r                 = wp_remote_get( add_query_arg( 'bsec', time(), rest_url( 'wp/v2/users' ) ), $args );
		$code              = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		$out['rest_users'] = array(
			'ok'    => $code ? in_array( $code, array( 401, 403, 404 ), true ) : null,
			'label' => __( 'Seznam uživatelů /wp-json/wp/v2/users pro nepřihlášené', 'bombora-secops' ),
			'info'  => $code ? sprintf( 'HTTP %d', $code ) . ( 200 === $code ? ' – ' . __( 'loginy jsou veřejné', 'bombora-secops' ) : '' ) : __( 'test se nepodařil (loopback)', 'bombora-secops' ),
		);

		$admins             = get_users( array( 'role' => 'administrator', 'number' => 1, 'fields' => 'ID' ) );
		$aid                = $admins ? (int) $admins[0] : 1;
		$r                  = wp_remote_get( add_query_arg( 'author', $aid, home_url( '/' ) ), $args );
		$code               = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
		$loc                = is_wp_error( $r ) ? '' : (string) wp_remote_retrieve_header( $r, 'location' );
		$leaks              = 200 === $code || ( '' !== $loc && str_contains( $loc, '/author/' ) );
		$out['author_enum'] = array(
			'ok'    => $code ? ! $leaks : null,
			'label' => __( 'Výčet autorů ?author=N', 'bombora-secops' ),
			'info'  => $code ? sprintf( 'HTTP %d', $code ) . ( $loc ? ' → ' . esc_url_raw( $loc ) : '' ) : __( 'test se nepodařil (loopback)', 'bombora-secops' ),
		);

		if ( file_exists( ABSPATH . 'readme.html' ) ) {
			$r              = wp_remote_head( home_url( '/readme.html' ), $args );
			$code           = is_wp_error( $r ) ? 0 : (int) wp_remote_retrieve_response_code( $r );
			$out['readme']  = array(
				'ok'    => $code ? 200 !== $code : null,
				'label' => __( 'readme.html / license.txt veřejně dostupné', 'bombora-secops' ),
				'info'  => $code ? sprintf( 'HTTP %d', $code ) : __( 'test se nepodařil (loopback)', 'bombora-secops' ),
			);
		}

		set_transient( self::TEST, $out, 10 * MINUTE_IN_SECONDS );
		return $out;
	}

	/**
	 * Statické kontroly (bez HTTP).
	 *
	 * @return array<string,array{ok:?bool,label:string,info:string}>
	 */
	private static function checks(): array {
		$admins = get_users( array( 'role' => 'administrator', 'fields' => array( 'user_login' ) ) );
		$logins = wp_list_pluck( $admins, 'user_login' );

		$inactive = 0;
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( ! is_plugin_active( $file ) ) {
				++$inactive;
			}
		}

		$twofa = class_exists( 'Two_Factor_Core' ) || class_exists( 'WP2FA\\WP2FA' ) || defined( 'WORDFENCE_VERSION' ) || class_exists( 'AIO_WP_Security' ) || class_exists( 'ITSEC_Core' );

		return array(
			'file_edit' => array(
				'ok'    => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT,
				'label' => __( 'Editor souborů v administraci vypnutý', 'bombora-secops' ),
				'info'  => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ? 'DISALLOW_FILE_EDIT = true' : __( 'editor je zapnutý', 'bombora-secops' ),
			),
			'debug'     => array(
				'ok'    => ! ( defined( 'WP_DEBUG' ) && WP_DEBUG && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY ) ),
				'label' => __( 'Ladicí výpisy se nezobrazují návštěvníkům', 'bombora-secops' ),
				'info'  => defined( 'WP_DEBUG' ) && WP_DEBUG ? 'WP_DEBUG = true' : 'WP_DEBUG = false',
			),
			'admins'    => array(
				'ok'    => count( $logins ) <= 3,
				'label' => __( 'Administrátorské účty', 'bombora-secops' ),
				'info'  => count( $logins ) . ': ' . implode( ', ', $logins ),
			),
			'twofa'     => array(
				'ok'    => $twofa ? true : false,
				'label' => __( 'Dvoufázové ověření (2FA) pro administrátory', 'bombora-secops' ),
				'info'  => $twofa ? __( 'nalezen plugin s 2FA', 'bombora-secops' ) : __( 'žádný plugin s 2FA – doporučeno např. „Two Factor“', 'bombora-secops' ),
			),
			'inactive'  => array(
				'ok'    => 0 === $inactive,
				'label' => __( 'Neaktivní pluginy', 'bombora-secops' ),
				'info'  => (string) $inactive . ( $inactive ? ' – ' . __( 'nepoužívané pluginy smažte', 'bombora-secops' ) : '' ),
			),
			'htaccess'  => array(
				'ok'    => Htaccess::present(),
				'label' => __( 'Blok „Bombora SecOps“ v .htaccess', 'bombora-secops' ),
				'info'  => Htaccess::present() ? __( 'zapsán', 'bombora-secops' ) : ( Htaccess::supported() ? ( Htaccess::writable() ? __( 'nezapsán', 'bombora-secops' ) : __( '.htaccess není zapisovatelný', 'bombora-secops' ) ) : __( 'server není Apache/LiteSpeed – nastavte na serveru', 'bombora-secops' ) ),
			),
		);
	}

	/* ------------------------------------------------------------- Stránka */

	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$s      = Settings::all();
		$msg    = isset( $_GET['bsec_msg'] ) ? sanitize_key( wp_unslash( $_GET['bsec_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows   = array_merge( self::tests(), self::checks() );
		$labels = array(
			'rest_users'    => __( 'Skrýt seznam uživatelů v REST API (/wp-json/wp/v2/users) nepřihlášeným a zákazníkům', 'bombora-secops' ),
			'author_enum'   => __( 'Blokovat výčet autorů (?author=N, /author/…, sitemapa uživatelů, autor v oEmbed)', 'bombora-secops' ),
			'login_errors'  => __( 'Jednotná chyba přihlášení – neprozradí, zda login nebo e-mail existuje', 'bombora-secops' ),
			'login_guard'   => __( 'Omezit pokusy o přihlášení z jedné IP (wp-login i Můj účet)', 'bombora-secops' ),
			'file_edit'     => __( 'Vypnout editor souborů v administraci (DISALLOW_FILE_EDIT)', 'bombora-secops' ),
			'generators'    => __( 'Skrýt verzi WordPressu a WPML ve zdrojovém kódu', 'bombora-secops' ),
			'xmlrpc'        => __( 'Vypnout XML-RPC a pingback', 'bombora-secops' ),
			'headers'       => __( 'Bezpečnostní HTTP hlavičky (nosniff, SAMEORIGIN, Referrer-Policy, Permissions-Policy)', 'bombora-secops' ),
			'htaccess'      => __( 'Zakázat readme.html, license.txt, wp-config-sample.php a debug.log v .htaccess', 'bombora-secops' ),
			'app_passwords' => __( 'Vypnout aplikační hesla (jen pokud je nepoužívá žádná integrace!)', 'bombora-secops' ),
		);
		?>
		<div class="wrap">
			<h1>Bombora SecOps <small style="font-size:12px;color:#646970">v<?php echo esc_html( BOMBORA_SECOPS_VERSION ); ?></small></h1>

			<?php if ( 'unlocked' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'IP adresa byla odblokována.', 'bombora-secops' ); ?></p></div>
			<?php elseif ( 'badip' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p><?php esc_html_e( 'Neplatná IP adresa.', 'bombora-secops' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Stav zabezpečení', 'bombora-secops' ); ?></h2>
			<table class="widefat striped" style="max-width:980px">
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php
					$icon  = null === $row['ok'] ? '⚪' : ( $row['ok'] ? '✅' : '⚠️' );
					?>
					<tr>
						<td style="width:28px"><?php echo esc_html( $icon ); ?></td>
						<td><strong><?php echo esc_html( $row['label'] ); ?></strong></td>
						<td><code><?php echo esc_html( $row['info'] ); ?></code></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px">
				<input type="hidden" name="action" value="bombora_secops_retest">
				<?php wp_nonce_field( 'bombora_secops_retest' ); ?>
				<?php submit_button( __( 'Otestovat znovu', 'bombora-secops' ), 'secondary small', 'submit', false ); ?>
				<span class="description"><?php esc_html_e( 'Živé testy běží jako anonymní návštěvník; výsledek se drží 10 minut. Po změně nastavení vyčistěte i cache stránek.', 'bombora-secops' ); ?></span>
			</form>

			<h2><?php esc_html_e( 'Nastavení', 'bombora-secops' ); ?></h2>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<?php foreach ( $labels as $key => $label ) : ?>
						<tr>
							<th scope="row" style="width:40px;padding-right:0">
								<input type="checkbox" id="bsec-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( Settings::OPTION . '[' . $key . ']' ); ?>" value="1" <?php checked( 1, $s[ $key ] ); ?>>
							</th>
							<td><label for="bsec-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
							<?php if ( 'login_guard' === $key ) : ?>
								<p style="margin-top:6px">
									<?php
									printf(
										/* translators: 1: attempts input, 2: window input, 3: lockout input */
										esc_html__( 'Po %1$s chybných pokusech během %2$s min zablokovat IP na %3$s min.', 'bombora-secops' ),
										'<input type="number" min="1" max="50" class="small-text" name="' . esc_attr( Settings::OPTION . '[guard_attempts]' ) . '" value="' . esc_attr( (string) $s['guard_attempts'] ) . '">', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										'<input type="number" min="1" max="1440" class="small-text" name="' . esc_attr( Settings::OPTION . '[guard_window]' ) . '" value="' . esc_attr( (string) $s['guard_window'] ) . '">', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
										'<input type="number" min="1" max="1440" class="small-text" name="' . esc_attr( Settings::OPTION . '[guard_lockout]' ) . '" value="' . esc_attr( (string) $s['guard_lockout'] ) . '">' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									);
									?>
								</p>
								<p class="description">
									<?php
									printf(
										/* translators: %s: IP */
										esc_html__( 'Vaše aktuální IP: %s. Za Cloudflare/proxy nastavte ve wp-config.php BOMBORA_SECOPS_IP_HEADER.', 'bombora-secops' ),
										'<code>' . esc_html( Login_Guard::client_ip() ) . '</code>'
									);
									?>
								</p>
							<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Odblokovat IP', 'bombora-secops' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="bombora_secops_unlock">
				<?php wp_nonce_field( 'bombora_secops_unlock' ); ?>
				<input type="text" name="ip" class="regular-text" placeholder="203.0.113.7">
				<?php submit_button( __( 'Odblokovat', 'bombora-secops' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Poslední události', 'bombora-secops' ); ?></h2>
			<?php $log = array_reverse( Log::all() ); ?>
			<?php if ( ! $log ) : ?>
				<p><?php esc_html_e( 'Zatím žádné blokace.', 'bombora-secops' ); ?></p>
			<?php else : ?>
				<table class="widefat striped" style="max-width:980px">
					<thead><tr><th><?php esc_html_e( 'Čas', 'bombora-secops' ); ?></th><th><?php esc_html_e( 'Událost', 'bombora-secops' ); ?></th><th>IP</th><th><?php esc_html_e( 'Login', 'bombora-secops' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( array_slice( $log, 0, 50 ) as $row ) : ?>
						<tr>
							<td><?php echo esc_html( wp_date( 'j. n. Y H:i', (int) $row['t'] ) ); ?></td>
							<td><?php echo esc_html( 'lockout' === $row['e'] ? __( 'IP zablokována', 'bombora-secops' ) : __( 'IP odblokována', 'bombora-secops' ) ); ?></td>
							<td><code><?php echo esc_html( $row['i'] ); ?></code></td>
							<td><?php echo esc_html( $row['d'] ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}
}
