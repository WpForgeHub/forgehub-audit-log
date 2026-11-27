<?php
/**
 * Event logger for ForgeHub Admin Activity & Audit Log Lite.
 *
 * @package ForgeHub_Audit_Log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Captures core admin security events.
 */
final class WPFH_AAL_Logger {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AAL_Logger|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AAL_Logger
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
		if ( defined( 'WPFH_AAL_DISABLE' ) && WPFH_AAL_DISABLE ) {
			return;
		}

		$settings = WPFH_AAL_Settings::get();
		if ( empty( $settings['enabled'] ) ) {
			return;
		}

		if ( ! empty( $settings['track_post_delete'] ) ) {
			add_action( 'before_delete_post', array( $this, 'on_before_delete_post' ), 10, 1 );
			add_action( 'wp_trash_post', array( $this, 'on_trash_post' ), 10, 1 );
		}

		if ( ! empty( $settings['track_plugin_events'] ) ) {
			add_action( 'activated_plugin', array( $this, 'on_activated_plugin' ), 10, 2 );
			add_action( 'deactivated_plugin', array( $this, 'on_deactivated_plugin' ), 10, 2 );
			add_action( 'deleted_plugin', array( $this, 'on_deleted_plugin' ), 10, 2 );
		}

		if ( ! empty( $settings['track_user_login'] ) ) {
			add_action( 'wp_login', array( $this, 'on_user_login' ), 10, 2 );
		}

		if ( ! empty( $settings['track_failed_login'] ) ) {
			add_action( 'wp_login_failed', array( $this, 'on_user_login_failed' ), 10, 1 );
		}
	}

	/**
	 * Resolve client IP address safely.
	 *
	 * @return string
	 */
	public static function get_client_ip() {
		$settings = WPFH_AAL_Settings::get();
		$ip       = '';

		if ( ! empty( $settings['trust_proxy_headers'] ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
			$parts     = explode( ',', $forwarded );
			$candidate = trim( $parts[0] );
			if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
				$ip = $candidate;
			}
		}

		if ( '' === $ip && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$remote = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
			if ( filter_var( $remote, FILTER_VALIDATE_IP ) ) {
				$ip = $remote;
			}
		}

		return '' !== $ip ? $ip : '0.0.0.0';
	}

	/**
	 * Resolve current actor ID and login.
	 *
	 * @return array{user_id: int, user_login: string}
	 */
	public static function get_current_actor() {
		$user = wp_get_current_user();
		if ( $user instanceof WP_User && $user->exists() ) {
			return array(
				'user_id'    => (int) $user->ID,
				'user_login' => (string) $user->user_login,
			);
		}
		return array(
			'user_id'    => 0,
			'user_login' => 'system',
		);
	}

	/**
	 * Log permanent post deletion.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_before_delete_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( in_array( $post->post_type, array( 'revision', 'auto-draft', 'nav_menu_item' ), true ) ) {
			return;
		}

		$actor = self::get_current_actor();
		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $actor['user_id'],
				'user_login'   => $actor['user_login'],
				'event_type'   => 'post_deleted',
				'object_type'  => $post->post_type,
				'object_label' => sprintf( '#%d %s', (int) $post->ID, $post->post_title ? $post->post_title : '(no title)' ),
				'ip_address'   => self::get_client_ip(),
				'details'      => sprintf( 'Post type: %s, Status: %s', $post->post_type, $post->post_status ),
			)
		);
	}

	/**
	 * Log post moved to trash.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function on_trash_post( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return;
		}
		if ( in_array( $post->post_type, array( 'revision', 'auto-draft', 'nav_menu_item' ), true ) ) {
			return;
		}

		$actor = self::get_current_actor();
		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $actor['user_id'],
				'user_login'   => $actor['user_login'],
				'event_type'   => 'post_trashed',
				'object_type'  => $post->post_type,
				'object_label' => sprintf( '#%d %s', (int) $post->ID, $post->post_title ? $post->post_title : '(no title)' ),
				'ip_address'   => self::get_client_ip(),
				'details'      => sprintf( 'Moved to trash (%s)', $post->post_type ),
			)
		);
	}

	/**
	 * Log plugin activation.
	 *
	 * @param string $plugin       Plugin basename.
	 * @param bool   $network_wide Network activated.
	 * @return void
	 */
	public function on_activated_plugin( $plugin, $network_wide = false ) {
		$actor = self::get_current_actor();
		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $actor['user_id'],
				'user_login'   => $actor['user_login'],
				'event_type'   => 'plugin_activated',
				'object_type'  => 'plugin',
				'object_label' => (string) $plugin,
				'ip_address'   => self::get_client_ip(),
				'details'      => $network_wide ? 'Network activated' : 'Site activated',
			)
		);
	}

	/**
	 * Log plugin deactivation.
	 *
	 * @param string $plugin       Plugin basename.
	 * @param bool   $network_wide Network deactivated.
	 * @return void
	 */
	public function on_deactivated_plugin( $plugin, $network_wide = false ) {
		$actor = self::get_current_actor();
		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $actor['user_id'],
				'user_login'   => $actor['user_login'],
				'event_type'   => 'plugin_deactivated',
				'object_type'  => 'plugin',
				'object_label' => (string) $plugin,
				'ip_address'   => self::get_client_ip(),
				'details'      => $network_wide ? 'Network deactivated' : 'Site deactivated',
			)
		);
	}

	/**
	 * Log plugin deletion.
	 *
	 * @param string $plugin_file Plugin file basename.
	 * @param bool   $deleted     Whether deletion succeeded.
	 * @return void
	 */
	public function on_deleted_plugin( $plugin_file, $deleted ) {
		if ( ! $deleted ) {
			return;
		}
		$actor = self::get_current_actor();
		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $actor['user_id'],
				'user_login'   => $actor['user_login'],
				'event_type'   => 'plugin_deleted',
				'object_type'  => 'plugin',
				'object_label' => (string) $plugin_file,
				'ip_address'   => self::get_client_ip(),
				'details'      => 'Plugin files deleted',
			)
		);
	}

	/**
	 * Log successful user login.
	 *
	 * @param string  $user_login Username.
	 * @param WP_User $user       User object.
	 * @return void
	 */
	public function on_user_login( $user_login, $user ) {
		$uid   = ( $user instanceof WP_User ) ? (int) $user->ID : 0;
		$roles = ( $user instanceof WP_User && is_array( $user->roles ) ) ? implode( ', ', $user->roles ) : '';

		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $uid,
				'user_login'   => (string) $user_login,
				'event_type'   => 'user_login',
				'object_type'  => 'user',
				'object_label' => (string) $user_login,
				'ip_address'   => self::get_client_ip(),
				'details'      => '' !== $roles ? sprintf( 'Roles: %s', $roles ) : 'Authenticated session',
			)
		);
	}

	/**
	 * Log failed user login attempt.
	 *
	 * @param string $username Attempted username.
	 * @return void
	 */
	public function on_user_login_failed( $username ) {
		WPFH_AAL_DB::insert(
			array(
				'user_id'      => 0,
				'user_login'   => sanitize_text_field( (string) $username ),
				'event_type'   => 'user_login_failed',
				'object_type'  => 'user',
				'object_label' => sanitize_text_field( (string) $username ),
				'ip_address'   => self::get_client_ip(),
				'details'      => 'Failed authentication attempt',
			)
		);
	}
}
