<?php
/**
 * Database layer for ForgeHub Admin Activity & Audit Log Lite.
 *
 * @package ForgeHub_Audit_Log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Audit log database repository.
 */
final class WPFH_AAL_DB {

	/**
	 * Cache group for log queries.
	 */
	const CACHE_GROUP = 'wpfh_aal';

	/**
	 * Return full table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wpfh_aal_logs';
	}

	/**
	 * Install or upgrade database table.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;
		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			created_at datetime NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_login varchar(60) NOT NULL DEFAULT '',
			event_type varchar(50) NOT NULL DEFAULT '',
			object_type varchar(40) NOT NULL DEFAULT '',
			object_label varchar(255) NOT NULL DEFAULT '',
			ip_address varchar(45) NOT NULL DEFAULT '',
			details text NULL,
			PRIMARY KEY  (id),
			KEY created_at (created_at),
			KEY event_type (event_type),
			KEY user_id (user_id)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
		update_option( 'wpfh_aal_db_version', WPFH_AAL_DB_VERSION, false );
	}

	/**
	 * Ensure table exists if plugin was deployed without activation hook.
	 *
	 * @return void
	 */
	public static function maybe_install() {
		if ( get_option( 'wpfh_aal_db_version', '' ) !== WPFH_AAL_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Insert a new audit log entry and enforce retention policy.
	 *
	 * @param array $entry Event data.
	 * @return int Inserted row ID or 0.
	 */
	public static function insert( $entry ) {
		global $wpdb;
		self::maybe_install();

		$table = self::table_name();
		$data  = array(
			'created_at'   => current_time( 'mysql', true ),
			'user_id'      => isset( $entry['user_id'] ) ? absint( $entry['user_id'] ) : 0,
			'user_login'   => isset( $entry['user_login'] ) ? substr( sanitize_text_field( (string) $entry['user_login'] ), 0, 60 ) : '',
			'event_type'   => isset( $entry['event_type'] ) ? substr( sanitize_key( (string) $entry['event_type'] ), 0, 50 ) : '',
			'object_type'  => isset( $entry['object_type'] ) ? substr( sanitize_key( (string) $entry['object_type'] ), 0, 40 ) : '',
			'object_label' => isset( $entry['object_label'] ) ? substr( sanitize_text_field( (string) $entry['object_label'] ), 0, 255 ) : '',
			'ip_address'   => isset( $entry['ip_address'] ) ? substr( sanitize_text_field( (string) $entry['ip_address'] ), 0, 45 ) : '',
			'details'      => isset( $entry['details'] ) ? sanitize_textarea_field( (string) $entry['details'] ) : '',
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$inserted = $wpdb->insert(
			$table,
			$data,
			array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( ! $inserted ) {
			return 0;
		}

		$row_id = (int) $wpdb->insert_id;
		self::enforce_retention();
		self::flush_cache();

		if ( class_exists( 'WPFH_Review_Nudge' ) ) {
			WPFH_Review_Nudge::increment_actions( 'wpfh_aal' );
		}

		return $row_id;
	}

	/**
	 * Enforce Free 50-record cap or Pro retention days.
	 *
	 * @return void
	 */
	public static function enforce_retention() {
		global $wpdb;

		if ( ! wpfh_aal_is_pro() ) {
			$limit = absint( WPFH_AAL_FREE_LIMIT );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cutoff_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}wpfh_aal_logs ORDER BY id DESC LIMIT 1 OFFSET %d", $limit ) );
			if ( $cutoff_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wpfh_aal_logs WHERE id <= %d", absint( $cutoff_id ) ) );
			}
			return;
		}

		$settings = WPFH_AAL_Settings::get();
		$days     = isset( $settings['retention_days'] ) ? absint( $settings['retention_days'] ) : 0;
		if ( $days > 0 ) {
			$cutoff_date = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}wpfh_aal_logs WHERE created_at < %s", $cutoff_date ) );
		}
	}

	/**
	 * Query audit logs with optional Pro filters.
	 *
	 * @param array $args Query args.
	 * @return array{rows: array, total: int}
	 */
	public static function query( $args = array() ) {
		global $wpdb;
		self::maybe_install();

		$is_pro = wpfh_aal_is_pro();
		$per    = isset( $args['per_page'] ) ? max( 1, min( 5000, absint( $args['per_page'] ) ) ) : 50;
		$page   = isset( $args['paged'] ) ? max( 1, absint( $args['paged'] ) ) : 1;
		$offset = ( $page - 1 ) * $per;

		if ( ! $is_pro ) {
			$per    = WPFH_AAL_FREE_LIMIT;
			$offset = 0;
		}

		$user_id    = ( $is_pro && ! empty( $args['user_id'] ) ) ? absint( $args['user_id'] ) : 0;
		$event_type = ( $is_pro && ! empty( $args['event_type'] ) ) ? sanitize_key( (string) $args['event_type'] ) : '';
		$date_from  = ( $is_pro && ! empty( $args['date_from'] ) ) ? sanitize_text_field( (string) $args['date_from'] ) . ' 00:00:00' : '';
		$date_to    = ( $is_pro && ! empty( $args['date_to'] ) ) ? sanitize_text_field( (string) $args['date_to'] ) . ' 23:59:59' : '';
		$search_raw = ( $is_pro && ! empty( $args['search'] ) ) ? sanitize_text_field( (string) $args['search'] ) : '';
		$search     = '' !== $search_raw ? '%' . $wpdb->esc_like( $search_raw ) . '%' : '';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}wpfh_aal_logs WHERE (%d = 0 OR user_id = %d) AND (%s = '' OR event_type = %s) AND (%s = '' OR created_at >= %s) AND (%s = '' OR created_at <= %s) AND (%s = '' OR user_login LIKE %s OR object_label LIKE %s OR ip_address LIKE %s OR details LIKE %s)",
				$user_id,
				$user_id,
				$event_type,
				$event_type,
				$date_from,
				$date_from,
				$date_to,
				$date_to,
				$search,
				$search,
				$search,
				$search,
				$search
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$wpdb->prefix}wpfh_aal_logs WHERE (%d = 0 OR user_id = %d) AND (%s = '' OR event_type = %s) AND (%s = '' OR created_at >= %s) AND (%s = '' OR created_at <= %s) AND (%s = '' OR user_login LIKE %s OR object_label LIKE %s OR ip_address LIKE %s OR details LIKE %s) ORDER BY id DESC LIMIT %d OFFSET %d",
				$user_id,
				$user_id,
				$event_type,
				$event_type,
				$date_from,
				$date_from,
				$date_to,
				$date_to,
				$search,
				$search,
				$search,
				$search,
				$search,
				$per,
				$offset
			),
			ARRAY_A
		);

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Summary stats for KPI cards.
	 *
	 * @return array
	 */
	public static function get_stats() {
		$cached = wp_cache_get( 'stats', self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		self::maybe_install();
		$today = gmdate( 'Y-m-d' ) . ' 00:00:00';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wpfh_aal_logs" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$today_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpfh_aal_logs WHERE created_at >= %s", $today ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$login_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}wpfh_aal_logs WHERE event_type = %s", 'user_login' ) );

		$stats = array(
			'total'  => $total,
			'today'  => $today_count,
			'logins' => $login_count,
		);

		wp_cache_set( 'stats', $stats, self::CACHE_GROUP, 60 );
		return $stats;
	}

	/**
	 * Clear all audit log records.
	 *
	 * @return void
	 */
	public static function clear_all() {
		global $wpdb;
		self::maybe_install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( "TRUNCATE TABLE {$wpdb->prefix}wpfh_aal_logs" );
		self::flush_cache();
	}

	/**
	 * Flush object cache keys.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		wp_cache_delete( 'stats', self::CACHE_GROUP );
	}
}
