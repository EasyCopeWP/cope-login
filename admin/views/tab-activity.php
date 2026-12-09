<?php
/**
 * Activity Log & Session Management Tab View for Cope Login
 *
 * @package Cope_Login
 *
 * @var array  $sec_opts     Merged security options.
 * @var array  $audit_logs   Recent audit log events.
 * @var string $event_filter Current filter value.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="copewp-tab-content <?php echo 'activity' === $active_tab ? 'active' : ''; ?>" id="tab-activity">
	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-admin-users"></span>
			<h3><?php esc_html_e( 'Active Session Management', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-setting-row">
				<div class="copewp-setting-row__info">
					<span class="copewp-setting-row__title"><?php esc_html_e( 'Emergency Session Control', 'cope-login' ); ?></span>
					<p class="description"><?php esc_html_e( 'Force-log out all other active user sessions across the entire site (your current browser session stays signed in).', 'cope-login' ); ?></p>
				</div>
				<div class="copewp-setting-row__control">
					<button type="button" id="copewp-terminate-sessions" class="button button-secondary">
						<?php esc_html_e( 'Terminate All Other Sessions', 'cope-login' ); ?>
					</button>
				</div>
			</div>
		</div>
	</div>

	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-list-view"></span>
			<h3><?php esc_html_e( 'Login & Security Activity Log', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-customizer-section">
				<div class="copewp-field-row-grid">
					<div class="copewp-field-group">
						<label><?php esc_html_e( 'Audit Logging', 'cope-login' ); ?></label>
						<div class="copewp-switch-field">
							<input type="checkbox" id="enable_audit_log" name="cope_login_security_options[enable_audit_log]" value="1" <?php checked( $sec_opts['enable_audit_log'], true ); ?>>
							<label for="enable_audit_log"><?php esc_html_e( 'Record login & blocked events', 'cope-login' ); ?></label>
						</div>
					</div>
					<div class="copewp-field-group">
						<label for="audit_retention_days"><?php esc_html_e( 'Retention Period', 'cope-login' ); ?></label>
						<div class="mk-sec-input-group-compact">
							<input type="number" id="audit_retention_days" name="cope_login_security_options[audit_retention_days]" min="1" max="365" value="<?php echo esc_attr( $sec_opts['audit_retention_days'] ); ?>">
							<span class="mk-sec-input-group__suffix"><?php esc_html_e( 'days', 'cope-login' ); ?></span>
						</div>
					</div>
					<div class="copewp-field-group">
						<label for="copewp-audit-filter"><?php esc_html_e( 'Filter Events', 'cope-login' ); ?></label>
						<div class="copewp-inline-actions">
							<select id="copewp-audit-filter">
								<option value="all"><?php esc_html_e( 'All Events', 'cope-login' ); ?></option>
								<option value="success"><?php esc_html_e( 'Successful Logins', 'cope-login' ); ?></option>
								<option value="failed"><?php esc_html_e( 'Failed Logins', 'cope-login' ); ?></option>
								<option value="lockout"><?php esc_html_e( 'IP Lockouts', 'cope-login' ); ?></option>
								<option value="bot_blocked"><?php esc_html_e( 'Blocked Bots', 'cope-login' ); ?></option>
								<option value="wp_login_blocked"><?php esc_html_e( 'Blocked wp-login.php', 'cope-login' ); ?></option>
								<option value="xmlrpc_blocked"><?php esc_html_e( 'Blocked XML-RPC', 'cope-login' ); ?></option>
							</select>
							<button type="button" id="copewp-clear-logs" class="button button-link-delete">
								<?php esc_html_e( 'Clear Log', 'cope-login' ); ?>
							</button>
						</div>
					</div>
				</div>

				<?php if ( empty( $audit_logs ) ) : ?>
					<p class="description" id="copewp-empty-logs"><?php esc_html_e( 'No login or security events recorded yet.', 'cope-login' ); ?></p>
				<?php else : ?>
					<div class="copewp-table-wrap table-container">
						<table class="copewp-data-table" id="copewp-audit-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Time', 'cope-login' ); ?></th>
									<th><?php esc_html_e( 'Event', 'cope-login' ); ?></th>
									<th><?php esc_html_e( 'Username', 'cope-login' ); ?></th>
									<th><?php esc_html_e( 'IP Address', 'cope-login' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $audit_logs as $copewp_row ) : ?>
									<?php
									$copewp_event = isset( $copewp_row['event'] ) ? (string) $copewp_row['event'] : 'unknown';
									if ( isset( $copewp_row['time'] ) ) {
										$copewp_timestamp = (int) $copewp_row['time'];
										$copewp_time      = function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i:s', $copewp_timestamp ) : date_i18n( 'Y-m-d H:i:s', $copewp_timestamp );
									} else {
										$copewp_time = '-';
									}
									?>
									<tr data-event="<?php echo esc_attr( $copewp_event ); ?>">
										<td><?php echo esc_html( $copewp_time ); ?></td>
										<td><span class="copewp-badge copewp-badge--<?php echo esc_attr( $copewp_event ); ?>"><?php echo esc_html( str_replace( '_', ' ', $copewp_event ) ); ?></span></td>
										<td><?php echo esc_html( ! empty( $copewp_row['username'] ) ? $copewp_row['username'] : '-' ); ?></td>
										<td><code><?php echo esc_html( ! empty( $copewp_row['ip'] ) ? $copewp_row['ip'] : '-' ); ?></code></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</div>
</div><!-- #tab-activity -->
