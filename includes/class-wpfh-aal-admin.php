<?php
/**
 * Admin UI for ForgeHub Admin Activity & Audit Log Lite.
 *
 * @package ForgeHub_Audit_Log
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings and Activity Log viewer page.
 */
final class WPFH_AAL_Admin {

	/**
	 * Singleton instance.
	 *
	 * @var WPFH_AAL_Admin|null
	 */
	private static $instance = null;

	/**
	 * Return singleton instance.
	 *
	 * @return WPFH_AAL_Admin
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wpfh_aal_clear_logs', array( $this, 'handle_clear_logs' ) );
	}

	/**
	 * Register Settings > Audit Log submenu.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_options_page(
			__( 'Audit Log', 'forgehub-audit-log' ),
			__( 'Audit Log', 'forgehub-audit-log' ),
			'manage_options',
			'forgehub-audit-log',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register settings option.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			'wpfh_aal_settings_group',
			WPFH_AAL_Settings::OPTION_NAME,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'WPFH_AAL_Settings', 'sanitize' ),
				'default'           => WPFH_AAL_Settings::get_defaults(),
			)
		);
	}

	/**
	 * Enqueue admin CSS and JS with filemtime cache-busting.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook ) {
		if ( 'settings_page_forgehub-audit-log' !== $hook ) {
			return;
		}

		$css_file = WPFH_AAL_PATH . 'assets/css/admin.css';
		$js_file  = WPFH_AAL_PATH . 'assets/js/admin.js';

		wp_enqueue_style(
			'wpfh-aal-admin',
			WPFH_AAL_URL . 'assets/css/admin.css',
			array(),
			file_exists( $css_file ) ? (string) filemtime( $css_file ) : WPFH_AAL_VERSION
		);

		wp_enqueue_script(
			'wpfh-aal-admin',
			WPFH_AAL_URL . 'assets/js/admin.js',
			array(),
			file_exists( $js_file ) ? (string) filemtime( $js_file ) : WPFH_AAL_VERSION,
			true
		);
	}

	/**
	 * Handle Clear Logs form submission.
	 *
	 * @return void
	 */
	public function handle_clear_logs() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to perform this action.', 'forgehub-audit-log' ) );
		}
		check_admin_referer( 'wpfh_aal_clear_logs_action', 'wpfh_aal_clear_nonce' );
		WPFH_AAL_DB::clear_all();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'    => 'forgehub-audit-log',
					'cleared' => '1',
				),
				admin_url( 'options-general.php' )
			)
		);
		exit;
	}

	/**
	 * Render the admin settings and audit log screen.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = WPFH_AAL_Settings::get();
		$stats    = WPFH_AAL_DB::get_stats();
		$is_pro   = wpfh_aal_is_pro();
		$labels   = WPFH_AAL_Settings::get_event_labels();

		// Read-only filter query params for Pro log table.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cleared = isset( $_GET['cleared'] ) ? absint( wp_unslash( $_GET['cleared'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_user = isset( $_GET['aal_user'] ) ? absint( wp_unslash( $_GET['aal_user'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_event = isset( $_GET['aal_event'] ) ? sanitize_key( wp_unslash( $_GET['aal_event'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_from = isset( $_GET['aal_from'] ) ? sanitize_text_field( wp_unslash( $_GET['aal_from'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_to = isset( $_GET['aal_to'] ) ? sanitize_text_field( wp_unslash( $_GET['aal_to'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter_search = isset( $_GET['aal_s'] ) ? sanitize_text_field( wp_unslash( $_GET['aal_s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged = isset( $_GET['aal_paged'] ) ? max( 1, absint( wp_unslash( $_GET['aal_paged'] ) ) ) : 1;

		$per_page = $is_pro ? 25 : WPFH_AAL_FREE_LIMIT;
		$result   = WPFH_AAL_DB::query(
			array(
				'user_id'    => $filter_user,
				'event_type' => $filter_event,
				'date_from'  => $filter_from,
				'date_to'    => $filter_to,
				'search'     => $filter_search,
				'per_page'   => $per_page,
				'paged'      => $paged,
			)
		);
		$rows        = $result['rows'];
		$total_rows  = (int) $result['total'];
		$total_pages = $per_page > 0 ? (int) ceil( $total_rows / $per_page ) : 1;
		$users       = $is_pro ? get_users( array( 'fields' => array( 'ID', 'user_login' ), 'number' => 200 ) ) : array();
		?>
		<div class="wrap wpfh-aal-wrap">
			<div class="wpfh-aal-header">
				<div>
					<h1><?php esc_html_e( 'ForgeHub Admin Activity & Audit Log', 'forgehub-audit-log' ); ?></h1>
					<p class="wpfh-aal-subtitle">
						<?php esc_html_e( 'Track post deletions, plugin activations/deletions, and user logins locally with user ID, IP address, and UTC timestamp.', 'forgehub-audit-log' ); ?>
					</p>
				</div>
				<span class="wpfh-aal-badge <?php echo $is_pro ? 'wpfh-aal-badge-pro' : 'wpfh-aal-badge-free'; ?>">
					<?php echo $is_pro ? esc_html__( 'Pro Active', 'forgehub-audit-log' ) : esc_html__( 'Free Edition (Last 50 Logs)', 'forgehub-audit-log' ); ?>
				</span>
			</div>

			<?php if ( 1 === $cleared ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Audit log records have been cleared.', 'forgehub-audit-log' ); ?></p>
				</div>
			<?php endif; ?>

			<div class="wpfh-aal-kpis">
				<div class="wpfh-aal-kpi">
					<span class="wpfh-aal-kpi-label"><?php esc_html_e( 'Stored Events', 'forgehub-audit-log' ); ?></span>
					<strong class="wpfh-aal-kpi-value" id="wpfh-aal-kpi-total"><?php echo esc_html( (string) $stats['total'] ); ?></strong>
				</div>
				<div class="wpfh-aal-kpi">
					<span class="wpfh-aal-kpi-label"><?php esc_html_e( 'Events Today (UTC)', 'forgehub-audit-log' ); ?></span>
					<strong class="wpfh-aal-kpi-value" id="wpfh-aal-kpi-today"><?php echo esc_html( (string) $stats['today'] ); ?></strong>
				</div>
				<div class="wpfh-aal-kpi">
					<span class="wpfh-aal-kpi-label"><?php esc_html_e( 'User Logins Logged', 'forgehub-audit-log' ); ?></span>
					<strong class="wpfh-aal-kpi-value" id="wpfh-aal-kpi-logins"><?php echo esc_html( (string) $stats['logins'] ); ?></strong>
				</div>
				<div class="wpfh-aal-kpi">
					<span class="wpfh-aal-kpi-label"><?php esc_html_e( 'Retention Mode', 'forgehub-audit-log' ); ?></span>
					<strong class="wpfh-aal-kpi-value" id="wpfh-aal-kpi-retention">
						<?php
						if ( ! $is_pro ) {
							esc_html_e( 'Last 50', 'forgehub-audit-log' );
						} elseif ( ! empty( $settings['retention_days'] ) ) {
							/* translators: %d: number of retention days. */
							echo esc_html( sprintf( __( '%d Days', 'forgehub-audit-log' ), absint( $settings['retention_days'] ) ) );
						} else {
							esc_html_e( 'Unlimited', 'forgehub-audit-log' );
						}
						?>
					</strong>
				</div>
			</div>

			<div class="wpfh-aal-card">
				<div class="wpfh-aal-card-head">
					<h2><?php esc_html_e( 'Activity Log', 'forgehub-audit-log' ); ?></h2>
					<div class="wpfh-aal-card-actions">
						<?php if ( $is_pro ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfh-aal-inline-form">
								<input type="hidden" name="action" value="wpfh_aal_export_csv" />
								<?php wp_nonce_field( 'wpfh_aal_export_csv_action', 'wpfh_aal_export_nonce' ); ?>
								<input type="hidden" name="aal_user" value="<?php echo esc_attr( (string) $filter_user ); ?>" />
								<input type="hidden" name="aal_event" value="<?php echo esc_attr( $filter_event ); ?>" />
								<input type="hidden" name="aal_from" value="<?php echo esc_attr( $filter_from ); ?>" />
								<input type="hidden" name="aal_to" value="<?php echo esc_attr( $filter_to ); ?>" />
								<input type="hidden" name="aal_s" value="<?php echo esc_attr( $filter_search ); ?>" />
								<button type="submit" class="button button-primary" id="wpfh-aal-export-csv-btn">
									<?php esc_html_e( 'Export CSV', 'forgehub-audit-log' ); ?>
								</button>
							</form>
						<?php endif; ?>

						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpfh-aal-inline-form" id="wpfh-aal-clear-form">
							<input type="hidden" name="action" value="wpfh_aal_clear_logs" />
							<?php wp_nonce_field( 'wpfh_aal_clear_logs_action', 'wpfh_aal_clear_nonce' ); ?>
							<button type="submit" class="button button-secondary" id="wpfh-aal-clear-btn">
								<?php esc_html_e( 'Clear Logs', 'forgehub-audit-log' ); ?>
							</button>
						</form>
					</div>
				</div>

				<?php if ( $is_pro ) : ?>
					<form method="get" action="<?php echo esc_url( admin_url( 'options-general.php' ) ); ?>" class="wpfh-aal-filters" id="wpfh-aal-filter-form">
						<input type="hidden" name="page" value="forgehub-audit-log" />
						<select name="aal_user" aria-label="<?php esc_attr_e( 'Filter by user', 'forgehub-audit-log' ); ?>">
							<option value="0"><?php esc_html_e( 'All Users', 'forgehub-audit-log' ); ?></option>
							<?php foreach ( $users as $u ) : ?>
								<option value="<?php echo esc_attr( (string) $u->ID ); ?>" <?php selected( $filter_user, (int) $u->ID ); ?>>
									<?php echo esc_html( $u->user_login . ' (#' . (int) $u->ID . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<select name="aal_event" aria-label="<?php esc_attr_e( 'Filter by event type', 'forgehub-audit-log' ); ?>">
							<option value=""><?php esc_html_e( 'All Event Types', 'forgehub-audit-log' ); ?></option>
							<?php foreach ( $labels as $key => $lbl ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filter_event, $key ); ?>>
									<?php echo esc_html( $lbl ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<input type="date" name="aal_from" value="<?php echo esc_attr( $filter_from ); ?>" aria-label="<?php esc_attr_e( 'From date', 'forgehub-audit-log' ); ?>" />
						<input type="date" name="aal_to" value="<?php echo esc_attr( $filter_to ); ?>" aria-label="<?php esc_attr_e( 'To date', 'forgehub-audit-log' ); ?>" />
						<input type="search" name="aal_s" value="<?php echo esc_attr( $filter_search ); ?>" placeholder="<?php esc_attr_e( 'Search IP, object, user...', 'forgehub-audit-log' ); ?>" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'forgehub-audit-log' ); ?></button>
						<a href="<?php echo esc_url( admin_url( 'options-general.php?page=forgehub-audit-log' ) ); ?>" class="button button-link"><?php esc_html_e( 'Reset', 'forgehub-audit-log' ); ?></a>
					</form>
				<?php endif; ?>

				<div class="wpfh-aal-table-wrap">
					<table class="wpfh-aal-table" id="wpfh-aal-log-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Timestamp (UTC)', 'forgehub-audit-log' ); ?></th>
								<th><?php esc_html_e( 'User (ID)', 'forgehub-audit-log' ); ?></th>
								<th><?php esc_html_e( 'Event', 'forgehub-audit-log' ); ?></th>
								<th><?php esc_html_e( 'Object', 'forgehub-audit-log' ); ?></th>
								<th><?php esc_html_e( 'IP Address', 'forgehub-audit-log' ); ?></th>
								<th><?php esc_html_e( 'Details', 'forgehub-audit-log' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $rows ) ) : ?>
								<tr>
									<td colspan="6" class="wpfh-aal-empty">
										<?php esc_html_e( 'No activity logged yet. Events appear automatically as posts are deleted, plugins are toggled, or users sign in.', 'forgehub-audit-log' ); ?>
									</td>
								</tr>
							<?php else : ?>
								<?php foreach ( $rows as $row ) : ?>
									<?php
									$etype = (string) $row['event_type'];
									$elbl  = isset( $labels[ $etype ] ) ? $labels[ $etype ] : $etype;
									?>
									<tr>
										<td class="wpfh-aal-mono"><?php echo esc_html( (string) $row['created_at'] ); ?></td>
										<td>
											<strong><?php echo esc_html( (string) $row['user_login'] ); ?></strong>
											<span class="wpfh-aal-muted">(<?php echo esc_html( '#' . (int) $row['user_id'] ); ?>)</span>
										</td>
										<td><span class="wpfh-aal-pill wpfh-aal-pill-<?php echo esc_attr( $etype ); ?>"><?php echo esc_html( $elbl ); ?></span></td>
										<td><?php echo esc_html( (string) $row['object_label'] ); ?></td>
										<td class="wpfh-aal-mono"><?php echo esc_html( (string) $row['ip_address'] ); ?></td>
										<td><?php echo esc_html( (string) $row['details'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $is_pro && $total_pages > 1 ) : ?>
					<div class="wpfh-aal-pagination">
						<?php
						for ( $p = 1; $p <= min( $total_pages, 10 ); $p++ ) {
							$url = add_query_arg(
								array(
									'page'      => 'forgehub-audit-log',
									'aal_user'  => $filter_user,
									'aal_event' => $filter_event,
									'aal_from'  => $filter_from,
									'aal_to'    => $filter_to,
									'aal_s'     => $filter_search,
									'aal_paged' => $p,
								),
								admin_url( 'options-general.php' )
							);
							$cls = ( $p === $paged ) ? 'button button-primary' : 'button button-secondary';
							echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $url ) . '">' . esc_html( (string) $p ) . '</a> ';
						}
						?>
					</div>
				<?php endif; ?>
			</div>

			<div class="wpfh-aal-card">
				<h2><?php esc_html_e( 'Tracking Settings', 'forgehub-audit-log' ); ?></h2>
				<form method="post" action="options.php" id="wpfh-aal-settings-form">
					<?php settings_fields( 'wpfh_aal_settings_group' ); ?>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Enable Audit Logging', 'forgehub-audit-log' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
									<?php esc_html_e( 'Record admin activity events in the local database', 'forgehub-audit-log' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Tracked Events (Free)', 'forgehub-audit-log' ); ?></th>
							<td>
								<fieldset class="wpfh-aal-checks">
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[track_post_delete]" value="1" <?php checked( 1, (int) $settings['track_post_delete'] ); ?> />
										<?php esc_html_e( 'Post / Page trash & permanent deletion', 'forgehub-audit-log' ); ?>
									</label><br />
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[track_plugin_events]" value="1" <?php checked( 1, (int) $settings['track_plugin_events'] ); ?> />
										<?php esc_html_e( 'Plugin activation, deactivation, and deletion', 'forgehub-audit-log' ); ?>
									</label><br />
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[track_user_login]" value="1" <?php checked( 1, (int) $settings['track_user_login'] ); ?> />
										<?php esc_html_e( 'User logins (username, user ID, IP, timestamp)', 'forgehub-audit-log' ); ?>
									</label><br />
									<label>
										<input type="checkbox" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[track_failed_login]" value="1" <?php checked( 1, (int) $settings['track_failed_login'] ); ?> />
										<?php esc_html_e( 'Failed login attempts', 'forgehub-audit-log' ); ?>
									</label>
								</fieldset>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Reverse Proxy IP Header', 'forgehub-audit-log' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[trust_proxy_headers]" value="1" <?php checked( 1, (int) $settings['trust_proxy_headers'] ); ?> />
									<?php esc_html_e( 'Read X-Forwarded-For when behind a trusted proxy/CDN', 'forgehub-audit-log' ); ?>
								</label>
							</td>
						</tr>

						<?php if ( $is_pro ) : ?>
							<tr>
								<th scope="row">
									<label for="wpfh-aal-retention-days"><?php esc_html_e( 'Log Retention (Days — Pro)', 'forgehub-audit-log' ); ?></label>
								</th>
								<td>
									<input type="number" min="0" max="3650" id="wpfh-aal-retention-days" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[retention_days]" value="<?php echo esc_attr( (string) $settings['retention_days'] ); ?>" class="small-text" />
									<p class="description"><?php esc_html_e( 'Set to 0 for unlimited retention, or enter a number of days (e.g. 90 or 365) to automatically prune older entries.', 'forgehub-audit-log' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'New Administrator Email Alert (Pro)', 'forgehub-audit-log' ); ?></th>
								<td>
									<label>
										<input type="checkbox" id="wpfh-aal-alert-new-admin" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[alert_new_admin]" value="1" <?php checked( 1, (int) $settings['alert_new_admin'] ); ?> />
										<?php esc_html_e( 'Send an instant security email alert whenever a new Administrator account is created or promoted', 'forgehub-audit-log' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="wpfh-aal-alert-emails"><?php esc_html_e( 'Alert Recipient Emails (Pro)', 'forgehub-audit-log' ); ?></label>
								</th>
								<td>
									<input type="text" id="wpfh-aal-alert-emails" name="<?php echo esc_attr( WPFH_AAL_Settings::OPTION_NAME ); ?>[alert_emails]" value="<?php echo esc_attr( (string) $settings['alert_emails'] ); ?>" class="regular-text" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" />
									<p class="description"><?php esc_html_e( 'Comma-separated emails. Leave blank to notify the site administrator email.', 'forgehub-audit-log' ); ?></p>
								</td>
							</tr>
						<?php endif; ?>
					</table>
					<?php submit_button( __( 'Save Settings', 'forgehub-audit-log' ) ); ?>
				</form>
			</div>

			<?php if ( ! $is_pro ) : ?>
				<div class="wpfh-aal-footer-note">
					<span>
						<?php esc_html_e( 'Need unlimited log retention, user/date/event filtering, CSV export, and instant new-administrator email alerts?', 'forgehub-audit-log' ); ?>
					</span>
					<a href="<?php echo esc_url( wpfh_aal_get_upgrade_url() ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Priority Support & Pro', 'forgehub-audit-log' ); ?> &rarr;
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
