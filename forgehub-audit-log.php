<?php
/**
 * Plugin Name:       ForgeHub Admin Activity & Audit Log Lite
 * Plugin URI:        https://wpforgehub.com/product/audit-log/
 * Description:       Track post deletions, plugin activations/deletions, and user logins with user ID, IP, and timestamp (50-record Free log), plus Pro unlimited retention, filtering, CSV export, and new admin email alerts.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            WPForgeHub
 * Author URI:        https://wpforgehub.com
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       forgehub-audit-log
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WPFH_AAL_VERSION', '1.0.0' );
define( 'WPFH_AAL_DB_VERSION', '1.0.0' );
define( 'WPFH_AAL_FILE', __FILE__ );
define( 'WPFH_AAL_PATH', plugin_dir_path( __FILE__ ) );
define( 'WPFH_AAL_URL', plugin_dir_url( __FILE__ ) );
define( 'WPFH_AAL_FREE_LIMIT', 50 );

// <wpfh-pro-only>
/**
 * Freemius SDK helper wrapper (included only in the Pro build).
 *
 * @return object
 */
if ( ! function_exists( 'wpfh_aal_fs' ) ) {
	function wpfh_aal_fs() {
		global $wpfh_aal_fs;

		if ( ! isset( $wpfh_aal_fs ) ) {
			$fs_config = apply_filters(
				'wpfh_aal_fs_config',
				array(
					'id'         => get_option( 'wpfh_aal_fs_id', '' ),
					'public_key' => get_option( 'wpfh_aal_fs_public_key', '' ),
				)
			);
			$force_pro = defined( 'WPFH_AAL_FORCE_PRO' ) && WPFH_AAL_FORCE_PRO;
			$fs_path   = WPFH_AAL_PATH . 'freemius/start.php';

			if ( ! $force_pro && ! empty( $fs_config['id'] ) && ! empty( $fs_config['public_key'] ) && file_exists( $fs_path ) ) {
				require_once $fs_path;
				$wpfh_aal_fs = fs_dynamic_init(
					array(
						'id'             => (string) $fs_config['id'],
						'slug'           => 'forgehub-audit-log',
						'type'           => 'plugin',
						'public_key'     => (string) $fs_config['public_key'],
						'is_premium'     => false,
						'has_addons'     => false,
						'has_paid_plans' => true,
						'menu'           => array(
							'slug'       => 'forgehub-audit-log',
							'first-path' => 'options-general.php?page=forgehub-audit-log',
							'parent'     => array(
								'slug' => 'options-general.php',
							),
						),
					)
				);
				$wpfh_aal_fs->add_action( 'after_uninstall', 'wpfh_aal_uninstall_cleanup' );
			} else {
				$wpfh_aal_fs = new class( $force_pro ) {
					private $force_pro;

					public function __construct( $force_pro = false ) {
						$this->force_pro = (bool) $force_pro;
					}

					public function can_use_premium_code() {
						if ( $this->force_pro ) {
							return true;
						}
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_can_use_premium_code__forgehub-audit-log', false );
					}

					public function is__premium_only() {
						return $this->can_use_premium_code();
					}

					public function is_plan( $plan ) {
						// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
						return (bool) apply_filters( 'fs_is_plan__forgehub-audit-log', false, $plan );
					}

					public function get_upgrade_url() {
						return 'https://wpforgehub.com/product/audit-log/#pricing';
					}
				};
			}
		}

		return $wpfh_aal_fs;
	}

	wpfh_aal_fs();
}

/**
 * Cleanup plugin data on uninstall (Pro build via after_uninstall hook).
 *
 * @return void
 */
function wpfh_aal_uninstall_cleanup() {
	global $wpdb;
	delete_option( 'wpfh_aal_settings' );
	delete_option( 'wpfh_aal_db_version' );
	delete_option( 'wpfh_aal_review_nudge' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}wpfh_aal_logs" );
}
// </wpfh-pro-only>

/**
 * Return the canonical upgrade URL.
 *
 * @return string
 */
function wpfh_aal_get_upgrade_url() {
	$url = 'https://wpforgehub.com/product/audit-log/#pricing';
	// <wpfh-pro-only>
	if ( function_exists( 'wpfh_aal_fs' ) ) {
		$url = wpfh_aal_fs()->get_upgrade_url();
	}
	// </wpfh-pro-only>
	return $url;
}

/**
 * Check whether Pro features are available and licensed.
 *
 * @return bool
 */
function wpfh_aal_is_pro() {
	$is_pro = false;
	// <wpfh-pro-only>
	$is_pro = file_exists( WPFH_AAL_PATH . 'includes/pro/class-wpfh-aal-pro.php' )
		&& function_exists( 'wpfh_aal_fs' )
		&& wpfh_aal_fs()->can_use_premium_code();
	// </wpfh-pro-only>
	return $is_pro;
}

/**
 * Main Plugin Bootstrap Class.
 */
final class WPFH_AAL_Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AAL_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Review nudge instance.
	 *
	 * @var WPFH_Review_Nudge|null
	 */
	private $review_nudge = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AAL_Plugin
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'plugins_loaded', array( $this, 'init' ), 10 );
		add_filter( 'plugin_action_links_' . plugin_basename( WPFH_AAL_FILE ), array( $this, 'action_links' ) );
		register_activation_hook( WPFH_AAL_FILE, array( $this, 'on_activate' ) );
	}

	/**
	 * Initialize database table and default options on activation.
	 *
	 * @return void
	 */
	public function on_activate() {
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-aal-settings.php';
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-aal-db.php';

		WPFH_AAL_DB::install();

		if ( false === get_option( WPFH_AAL_Settings::OPTION_NAME, false ) ) {
			add_option( WPFH_AAL_Settings::OPTION_NAME, WPFH_AAL_Settings::get_defaults() );
		}
	}

	/**
	 * Initialize plugin modules.
	 *
	 * @return void
	 */
	public function init() {
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-review-nudge.php';
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-aal-settings.php';
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-aal-db.php';
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-aal-logger.php';
		require_once WPFH_AAL_PATH . 'includes/class-wpfh-aal-admin.php';

		WPFH_AAL_DB::maybe_install();

		$this->review_nudge = new WPFH_Review_Nudge(
			array(
				'plugin_slug'   => 'forgehub-audit-log',
				'plugin_name'   => 'ForgeHub Admin Activity & Audit Log Lite',
				'option_prefix' => 'wpfh_aal',
				'github_url'    => 'https://github.com/WpForgeHub/forgehub-audit-log',
				'min_actions'   => 5,
				'min_days'      => 7,
				'trigger_mode'  => 'or',
				'screens'       => array( 'settings_page_forgehub-audit-log' ),
			)
		);
		$this->review_nudge->register();

		WPFH_AAL_Logger::get_instance();
		WPFH_AAL_Admin::get_instance();

		// <wpfh-pro-only>
		if ( wpfh_aal_is_pro() ) {
			$pro_file = WPFH_AAL_PATH . 'includes/pro/class-wpfh-aal-pro.php';
			if ( file_exists( $pro_file ) ) {
				require_once $pro_file;
				WPFH_AAL_Pro::get_instance();
			}
		}
		// </wpfh-pro-only>
	}

	/**
	 * Add Settings and calm Pro/Support links on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public function action_links( $links ) {
		$settings_url = admin_url( 'options-general.php?page=forgehub-audit-log' );
		$custom_links = array(
			'<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'forgehub-audit-log' ) . '</a>',
		);

		if ( ! wpfh_aal_is_pro() ) {
			$custom_links[] = '<a href="' . esc_url( wpfh_aal_get_upgrade_url() ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Priority Support & Pro', 'forgehub-audit-log' ) . '</a>';
		}

		return array_merge( $custom_links, $links );
	}
}

WPFH_AAL_Plugin::get_instance();
