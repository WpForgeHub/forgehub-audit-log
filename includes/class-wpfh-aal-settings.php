<?php
/**
 * Settings helper for ForgeHub Admin Activity & Audit Log Lite.
 *
 * @package ForgeHub_Audit_Log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings manager.
 */
final class WPFH_AAL_Settings {

	/**
	 * Option name in wp_options.
	 */
	const OPTION_NAME = 'wpfh_aal_settings';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function get_defaults() {
		return array(
			'enabled'                  => 1,
			'track_post_delete'        => 1,
			'track_plugin_events'      => 1,
			'track_user_login'         => 1,
			'track_failed_login'       => 0,
			'trust_proxy_headers'      => 0,
			// Pro settings.
			'retention_days'           => 0,
			'alert_new_admin'          => 1,
			'alert_emails'             => '',
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION_NAME, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return wp_parse_args( $saved, self::get_defaults() );
	}

	/**
	 * Sanitize incoming settings.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::get_defaults();
		$current  = self::get();

		$clean = array(
			'enabled'             => ! empty( $input['enabled'] ) ? 1 : 0,
			'track_post_delete'   => ! empty( $input['track_post_delete'] ) ? 1 : 0,
			'track_plugin_events' => ! empty( $input['track_plugin_events'] ) ? 1 : 0,
			'track_user_login'    => ! empty( $input['track_user_login'] ) ? 1 : 0,
			'track_failed_login'  => ! empty( $input['track_failed_login'] ) ? 1 : 0,
			'trust_proxy_headers' => ! empty( $input['trust_proxy_headers'] ) ? 1 : 0,
			'retention_days'      => isset( $current['retention_days'] ) ? (int) $current['retention_days'] : (int) $defaults['retention_days'],
			'alert_new_admin'     => isset( $current['alert_new_admin'] ) ? (int) $current['alert_new_admin'] : (int) $defaults['alert_new_admin'],
			'alert_emails'        => isset( $current['alert_emails'] ) ? (string) $current['alert_emails'] : '',
		);

		if ( wpfh_aal_is_pro() ) {
			$clean['retention_days']  = isset( $input['retention_days'] ) ? max( 0, min( 3650, absint( $input['retention_days'] ) ) ) : 0;
			$clean['alert_new_admin'] = ! empty( $input['alert_new_admin'] ) ? 1 : 0;

			$raw_emails = isset( $input['alert_emails'] ) ? sanitize_text_field( (string) $input['alert_emails'] ) : '';
			$valid      = array();
			if ( '' !== $raw_emails ) {
				foreach ( explode( ',', $raw_emails ) as $part ) {
					$email = sanitize_email( trim( $part ) );
					if ( is_email( $email ) ) {
						$valid[] = $email;
					}
				}
			}
			$clean['alert_emails'] = implode( ', ', array_unique( $valid ) );
		}

		return $clean;
	}

	/**
	 * Supported event types and labels.
	 *
	 * @return array
	 */
	public static function get_event_labels() {
		return array(
			'post_deleted'       => __( 'Post Deleted', 'forgehub-audit-log' ),
			'post_trashed'       => __( 'Post Trashed', 'forgehub-audit-log' ),
			'plugin_activated'   => __( 'Plugin Activated', 'forgehub-audit-log' ),
			'plugin_deactivated' => __( 'Plugin Deactivated', 'forgehub-audit-log' ),
			'plugin_deleted'     => __( 'Plugin Deleted', 'forgehub-audit-log' ),
			'user_login'         => __( 'User Login', 'forgehub-audit-log' ),
			'user_login_failed'  => __( 'Failed Login', 'forgehub-audit-log' ),
			'admin_user_created' => __( 'Admin Created', 'forgehub-audit-log' ),
			'admin_role_granted' => __( 'Admin Role Granted', 'forgehub-audit-log' ),
		);
	}
}
