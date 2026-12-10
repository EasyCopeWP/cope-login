<?php
/**
 * Activity Log & Session Management Tab View for Cope Login
 *
 * @package Cope_Login
 *
 * @var array  $sec_opts     Merged security options.
 * @var array  $audit_logs   Recent audit log events.
 * @var array  $temp_links   Active temporary access links.
 * @var array  $roles        Site user role names.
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
			<span class="dashicons dashicons-clock"></span>
			<h3><?php esc_html_e( 'Temporary Expiring Access Links', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-customizer-section">
				<div class="copewp-field-row-grid copewp-field-row-grid--2">
					<div class="copewp-field-group">
						<label for="copewp_temp_label"><?php esc_html_e( 'Recipient Label or Email', 'cope-login' ); ?></label>
						<input type="text" id="copewp_temp_label" class="copewp-input-clean" placeholder="<?php esc_attr_e( 'Support Engineer / dev@agency.test', 'cope-login' ); ?>">
					</div>
					<div class="copewp-field-group">
						<label for="copewp_temp_role"><?php esc_html_e( 'Assigned Role', 'cope-login' ); ?></label>
						<select id="copewp_temp_role">
							<?php foreach ( $roles as $copewp_t_role_slug => $copewp_t_role_name ) : ?>
								<option value="<?php echo esc_attr( $copewp_t_role_slug ); ?>" <?php selected( $copewp_t_role_slug, 'editor' ); ?>>
									<?php echo esc_html( translate_user_role( $copewp_t_role_name ) ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="copewp-field-group">
						<label for="copewp_temp_hours"><?php esc_html_e( 'Expiration Window (2 Days Max)', 'cope-login' ); ?></label>
						<select id="copewp_temp_hours">
							<option value="1"><?php esc_html_e( '1 Hour', 'cope-login' ); ?></option>
							<option value="24" selected><?php esc_html_e( '24 Hours', 'cope-login' ); ?></option>
							<option value="48"><?php esc_html_e( '2 Days (48h Max)', 'cope-login' ); ?></option>
						</select>
					</div>
					<div class="copewp-field-group">
						<label for="copewp_temp_uses"><?php esc_html_e( 'Max Uses (3 Max) & Generate Link', 'cope-login' ); ?></label>
						<div class="copewp-inline-actions">
							<select id="copewp_temp_uses">
								<option value="1" selected><?php esc_html_e( '1 Use (Strict)', 'cope-login' ); ?></option>
								<option value="2"><?php esc_html_e( '2 Uses', 'cope-login' ); ?></option>
								<option value="3"><?php esc_html_e( '3 Uses (Max)', 'cope-login' ); ?></option>
							</select>
							<button type="button" id="copewp-create-temp-link" class="button button-primary">
								<?php esc_html_e( 'Generate Link', 'cope-login' ); ?>
							</button>
						</div>
					</div>
				</div>

				<div class="copewp-temp-stats-bar" id="copewp-temp-stats-bar">
					<span class="copewp-temp-stat-pill">
						<?php esc_html_e( 'Total Links Created:', 'cope-login' ); ?>
						<strong id="copewp-temp-total-created"><?php echo esc_html( (string) ( isset( $temp_stats['total_created'] ) ? (int) $temp_stats['total_created'] : 0 ) ); ?></strong>
					</span>
					<span id="copewp-temp-by-user-wrap" class="copewp-temp-by-user-wrap">
						<?php if ( ! empty( $temp_stats['by_user'] ) && is_array( $temp_stats['by_user'] ) ) : ?>
							<?php foreach ( $temp_stats['by_user'] as $copewp_creator_name => $copewp_creator_count ) : ?>
								<span class="copewp-badge copewp-badge--temp_link_created">
									<?php echo esc_html( $copewp_creator_name . ': ' . (int) $copewp_creator_count ); ?>
								</span>
							<?php endforeach; ?>
						<?php endif; ?>
					</span>
				</div>

				<div id="copewp-temp-link-banner" class="copewp-temp-link-banner" hidden>
					<div class="copewp-temp-link-banner__label"><?php esc_html_e( 'Access Link (copy now — token hash only is saved):', 'cope-login' ); ?></div>
					<div class="copewp-temp-link-banner__row">
						<code id="copewp-temp-link-url"></code>
						<button type="button" id="copewp-copy-temp-url" class="button button-secondary"><?php esc_html_e( 'Copy URL', 'cope-login' ); ?></button>
					</div>
				</div>

				<div id="copewp-temp-links-wrap">
					<?php if ( empty( $temp_links ) ) : ?>
						<p class="description" id="copewp-empty-temp-links"><?php esc_html_e( 'No active temporary access links.', 'cope-login' ); ?></p>
					<?php else : ?>
						<div class="copewp-table-wrap table-container">
							<table class="copewp-data-table" id="copewp-temp-links-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Label', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Role', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Created By', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Uses', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Expires', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Action', 'cope-login' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $temp_links as $copewp_link_id => $copewp_link ) : ?>
										<?php
										$copewp_exp_ts       = isset( $copewp_link['expires'] ) ? (int) $copewp_link['expires'] : 0;
										$copewp_exp_str      = $copewp_exp_ts > 0 ? ( function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', $copewp_exp_ts ) : date_i18n( 'Y-m-d H:i', $copewp_exp_ts ) ) : '-';
										$copewp_max_u        = isset( $copewp_link['max_uses'] ) ? max( 1, (int) $copewp_link['max_uses'] ) : 1;
										$copewp_uses         = isset( $copewp_link['uses'] ) ? (int) $copewp_link['uses'] : 0;
										$copewp_creator_name = ! empty( $copewp_link['created_by_login'] ) ? $copewp_link['created_by_login'] : '-';
										?>
										<tr data-link-id="<?php echo esc_attr( $copewp_link_id ); ?>">
											<td><strong><?php echo esc_html( ! empty( $copewp_link['label'] ) ? $copewp_link['label'] : $copewp_link_id ); ?></strong></td>
											<td><?php echo esc_html( ! empty( $copewp_link['role'] ) ? $copewp_link['role'] : '-' ); ?></td>
											<td><code><?php echo esc_html( $copewp_creator_name ); ?></code></td>
											<td><?php echo esc_html( $copewp_uses . ' / ' . $copewp_max_u ); ?></td>
											<td><?php echo esc_html( $copewp_exp_str ); ?></td>
											<td>
												<button type="button" class="button button-link-delete copewp-revoke-temp" data-link-id="<?php echo esc_attr( $copewp_link_id ); ?>">
													<?php esc_html_e( 'Revoke', 'cope-login' ); ?>
												</button>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>

				<div id="copewp-temp-history-wrap" class="copewp-temp-history-wrap">
					<h4 class="copewp-subsection-title"><?php esc_html_e( 'Creation History Log', 'cope-login' ); ?></h4>
					<?php if ( empty( $temp_stats['history'] ) ) : ?>
						<p class="description" id="copewp-empty-temp-history"><?php esc_html_e( 'No temporary access links have been created yet.', 'cope-login' ); ?></p>
					<?php else : ?>
						<div class="copewp-table-wrap table-container">
							<table class="copewp-data-table" id="copewp-temp-history-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Created At', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Created By', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Recipient', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Role', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Limit', 'cope-login' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( array_slice( $temp_stats['history'], 0, 20 ) as $copewp_hist ) : ?>
										<?php
										$copewp_h_ts   = isset( $copewp_hist['created_at'] ) ? (int) $copewp_hist['created_at'] : 0;
										$copewp_h_time = $copewp_h_ts > 0 ? ( function_exists( 'wp_date' ) ? wp_date( 'Y-m-d H:i', $copewp_h_ts ) : date_i18n( 'Y-m-d H:i', $copewp_h_ts ) ) : '-';
										$copewp_h_hrs  = isset( $copewp_hist['hours'] ) ? (int) $copewp_hist['hours'] : 24;
										$copewp_h_uses = isset( $copewp_hist['max_uses'] ) ? (int) $copewp_hist['max_uses'] : 1;
										?>
										<tr>
											<td><?php echo esc_html( $copewp_h_time ); ?></td>
											<td><code><?php echo esc_html( ! empty( $copewp_hist['created_by_login'] ) ? $copewp_hist['created_by_login'] : '-' ); ?></code></td>
											<td><strong><?php echo esc_html( ! empty( $copewp_hist['label'] ) ? $copewp_hist['label'] : '-' ); ?></strong></td>
											<td><?php echo esc_html( ! empty( $copewp_hist['role'] ) ? $copewp_hist['role'] : '-' ); ?></td>
											<td><?php echo esc_html( $copewp_h_hrs . 'h / ' . $copewp_h_uses . 'x' ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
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
								<option value="passkey_login"><?php esc_html_e( 'Passkey Logins', 'cope-login' ); ?></option>
								<option value="magic_login"><?php esc_html_e( 'Magic Link Logins', 'cope-login' ); ?></option>
								<option value="magic_sent"><?php esc_html_e( 'Magic Links Sent', 'cope-login' ); ?></option>
								<option value="temp_login"><?php esc_html_e( 'Temporary Access Logins', 'cope-login' ); ?></option>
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
