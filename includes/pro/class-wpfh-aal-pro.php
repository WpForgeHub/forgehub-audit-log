<?php
/**
 * Pro features for ForgeHub Admin Activity & Audit Log Lite.
 *
 * Includes CSV export and instant Administrator creation/promotion email alerts.
 *
 * @package ForgeHub_Audit_Log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pro module bootstrap.
 */
final class WPFH_AAL_Pro {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AAL_Pro|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AAL_Pro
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
		add_action( 'admin_post_wpfh_aal_export_csv', array( $this, 'handle_export_csv' ) );
		add_action( 'user_register', array( $this, 'on_user_register' ), 20, 1 );
		add_action( 'set_user_role', array( $this, 'on_set_user_role' ), 20, 3 );
	}

	/**
	 * Neutralize spreadsheet formula injection characters in CSV cells.
	 *
	 * @param string $value Raw cell string.
	 * @return string
	 */
	private function sanitize_csv_cell( $value ) {
		$val = (string) $value;
		if ( '' !== $val && in_array( $val[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $val;
		}
		return $val;
	}

	/**
	 * Export filtered audit logs as UTF-8 CSV.
	 *
	 * @return void
	 */
	public function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to export audit logs.', 'forgehub-audit-log' ) );
		}
		check_admin_referer( 'wpfh_aal_export_csv_action', 'wpfh_aal_export_nonce' );

		$args = array(
			'user_id'    => isset( $_POST['aal_user'] ) ? absint( wp_unslash( $_POST['aal_user'] ) ) : 0,
			'event_type' => isset( $_POST['aal_event'] ) ? sanitize_key( wp_unslash( $_POST['aal_event'] ) ) : '',
			'date_from'  => isset( $_POST['aal_from'] ) ? sanitize_text_field( wp_unslash( $_POST['aal_from'] ) ) : '',
			'date_to'    => isset( $_POST['aal_to'] ) ? sanitize_text_field( wp_unslash( $_POST['aal_to'] ) ) : '',
			'search'     => isset( $_POST['aal_s'] ) ? sanitize_text_field( wp_unslash( $_POST['aal_s'] ) ) : '',
			'per_page'   => 5000,
			'paged'      => 1,
		);

		$result   = WPFH_AAL_DB::query( $args );
		$rows     = $result['rows'];
		$filename = 'forgehub-audit-log-' . gmdate( 'Y-m-d-His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( false !== $out ) {
			// UTF-8 BOM for Excel compatibility.
			fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			fputcsv( $out, array( 'ID', 'Timestamp (UTC)', 'User ID', 'Username', 'Event Type', 'Object Type', 'Object', 'IP Address', 'Details' ) );
			foreach ( $rows as $row ) {
				fputcsv(
					$out,
					array(
						(int) $row['id'],
						$this->sanitize_csv_cell( $row['created_at'] ),
						(int) $row['user_id'],
						$this->sanitize_csv_cell( $row['user_login'] ),
						$this->sanitize_csv_cell( $row['event_type'] ),
						$this->sanitize_csv_cell( $row['object_type'] ),
						$this->sanitize_csv_cell( $row['object_label'] ),
						$this->sanitize_csv_cell( $row['ip_address'] ),
						$this->sanitize_csv_cell( $row['details'] ),
					)
				);
			}
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/**
	 * Detect newly created Administrator accounts and send instant alert.
	 *
	 * @param int $user_id Newly registered user ID.
	 * @return void
	 */
	public function on_user_register( $user_id ) {
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User || ! in_array( 'administrator', (array) $user->roles, true ) ) {
			return;
		}
		$this->record_and_alert_admin( $user, 'admin_user_created', 'New administrator account created' );
	}

	/**
	 * Detect existing user promoted to Administrator role.
	 *
	 * @param int    $user_id   User ID.
	 * @param string $role      New role.
	 * @param array  $old_roles Previous roles.
	 * @return void
	 */
	public function on_set_user_role( $user_id, $role, $old_roles ) {
		if ( 'administrator' !== $role || in_array( 'administrator', (array) $old_roles, true ) ) {
			return;
		}
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return;
		}
		$this->record_and_alert_admin( $user, 'admin_role_granted', 'Existing user promoted to administrator' );
	}

	/**
	 * Log admin privilege event and dispatch security email alert.
	 *
	 * @param WP_User $target_user Target user.
	 * @param string  $event_type  Event slug.
	 * @param string  $summary     Event summary.
	 * @return void
	 */
	private function record_and_alert_admin( WP_User $target_user, $event_type, $summary ) {
		$actor = WPFH_AAL_Logger::get_current_actor();
		$ip    = WPFH_AAL_Logger::get_client_ip();

		WPFH_AAL_DB::insert(
			array(
				'user_id'      => $actor['user_id'],
				'user_login'   => $actor['user_login'],
				'event_type'   => $event_type,
				'object_type'  => 'user',
				'object_label' => sprintf( '%s (#%d)', $target_user->user_login, (int) $target_user->ID ),
				'ip_address'   => $ip,
				'details'      => sprintf( '%s (%s)', $summary, $target_user->user_email ),
			)
		);

		$settings = WPFH_AAL_Settings::get();
		if ( empty( $settings['alert_new_admin'] ) ) {
			return;
		}

		$recipients = array();
		if ( ! empty( $settings['alert_emails'] ) ) {
			foreach ( explode( ',', (string) $settings['alert_emails'] ) as $part ) {
				$email = sanitize_email( trim( $part ) );
				if ( is_email( $email ) ) {
					$recipients[] = $email;
				}
			}
		}
		if ( empty( $recipients ) ) {
			$admin_email = sanitize_email( (string) get_option( 'admin_email' ) );
			if ( is_email( $admin_email ) ) {
				$recipients[] = $admin_email;
			}
		}

		if ( empty( $recipients ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf( '[%s] Security Alert: %s', $site_name, $summary );
		$body      = sprintf(
			"Security Alert from ForgeHub Admin Activity & Audit Log\n\nSite: %s (%s)\nEvent: %s\nTarget Account: %s (ID #%d, %s)\nPerformed By: %s (ID #%d)\nIP Address: %s\nTimestamp (UTC): %s\n",
			$site_name,
			home_url( '/' ),
			$summary,
			$target_user->user_login,
			(int) $target_user->ID,
			$target_user->user_email,
			$actor['user_login'],
			(int) $actor['user_id'],
			$ip,
			current_time( 'mysql', true )
		);

		wp_mail( $recipients, $subject, $body );
	}
}
