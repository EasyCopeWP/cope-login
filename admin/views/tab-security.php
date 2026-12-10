<?php
/**
 * Security Hardening Tab View for Cope Login
 *
 * @package Cope_Login
 *
 * @var array $sec_opts    Merged security options.
 * @var array $lockouts    Active IP lockouts.
 * @var array $roles       Editable WordPress role names keyed by slug.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="copewp-tab-content <?php echo 'security' === $active_tab ? 'active' : ''; ?>" id="tab-security">
	<!-- Brute-Force Rate Limiting -->
	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-shield-alt"></span>
			<h3><?php esc_html_e( 'Brute-Force Rate Limiting & IP Lockouts', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-customizer-section">
				<div class="copewp-setting-row">
					<div class="copewp-setting-row__info">
						<label class="copewp-setting-row__title" for="enable_rate_limit"><?php esc_html_e( 'Enable Login Rate Limiting', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Temporarily block IP addresses after repeated failed login attempts on your custom login URL.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-setting-row__control copewp-switch-field">
						<input type="checkbox" id="enable_rate_limit" name="cope_login_security_options[enable_rate_limit]" value="1" <?php checked( $sec_opts['enable_rate_limit'], true ); ?>>
					</div>
				</div>

				<div class="copewp-field-row-grid">
					<div class="copewp-field-group">
						<label for="max_attempts"><?php esc_html_e( 'Max Failed Attempts', 'cope-login' ); ?></label>
						<div class="mk-sec-input-group-compact">
							<input type="number" id="max_attempts" name="cope_login_security_options[max_attempts]" min="1" max="50" value="<?php echo esc_attr( $sec_opts['max_attempts'] ); ?>">
							<span class="mk-sec-input-group__suffix"><?php esc_html_e( 'tries', 'cope-login' ); ?></span>
						</div>
					</div>
					<div class="copewp-field-group">
						<label for="attempt_window"><?php esc_html_e( 'Tracking Window', 'cope-login' ); ?></label>
						<div class="mk-sec-input-group-compact">
							<input type="number" id="attempt_window" name="cope_login_security_options[attempt_window]" min="1" max="1440" value="<?php echo esc_attr( $sec_opts['attempt_window'] ); ?>">
							<span class="mk-sec-input-group__suffix"><?php esc_html_e( 'min', 'cope-login' ); ?></span>
						</div>
					</div>
					<div class="copewp-field-group">
						<label for="lockout_duration"><?php esc_html_e( 'Lockout Duration', 'cope-login' ); ?></label>
						<div class="mk-sec-input-group-compact">
							<input type="number" id="lockout_duration" name="cope_login_security_options[lockout_duration]" min="1" max="1440" value="<?php echo esc_attr( $sec_opts['lockout_duration'] ); ?>">
							<span class="mk-sec-input-group__suffix"><?php esc_html_e( 'min', 'cope-login' ); ?></span>
						</div>
					</div>
				</div>

				<div class="copewp-field-row-grid copewp-field-row-grid--2">
					<div class="copewp-field-group">
						<label><?php esc_html_e( 'Lockout Email Alert', 'cope-login' ); ?></label>
						<div class="copewp-switch-field">
							<input type="checkbox" id="notify_on_lockout" name="cope_login_security_options[notify_on_lockout]" value="1" <?php checked( $sec_opts['notify_on_lockout'], true ); ?>>
							<label for="notify_on_lockout"><?php esc_html_e( 'Email site admin when an IP is locked out', 'cope-login' ); ?></label>
						</div>
					</div>
					<div class="copewp-field-group">
						<label><?php esc_html_e( 'Proxy / CDN Headers', 'cope-login' ); ?></label>
						<div class="copewp-switch-field">
							<input type="checkbox" id="trust_proxy_headers" name="cope_login_security_options[trust_proxy_headers]" value="1" <?php checked( $sec_opts['trust_proxy_headers'], true ); ?>>
							<label for="trust_proxy_headers"><?php esc_html_e( 'Trust Cloudflare / X-Forwarded-For IP headers', 'cope-login' ); ?></label>
						</div>
					</div>
				</div>

				<div class="copewp-field-row">
					<div class="copewp-field-label">
						<label for="ip_allowlist"><?php esc_html_e( 'IP Allowlist', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'One IP or IPv4 CIDR per line (e.g., 203.0.113.10 or 192.168.1.0/24). Allowlisted IPs are never locked out.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-field-control">
						<textarea id="ip_allowlist" name="cope_login_security_options[ip_allowlist]" rows="3" class="large-text" placeholder="127.0.0.1"><?php echo esc_textarea( $sec_opts['ip_allowlist'] ); ?></textarea>
					</div>
				</div>

				<div class="copewp-field-row">
					<div class="copewp-field-label">
						<label><?php esc_html_e( 'Currently Locked IPs', 'cope-login' ); ?></label>
					</div>
					<?php if ( empty( $lockouts ) ) : ?>
						<p class="description" id="copewp-no-lockouts"><?php esc_html_e( 'No IP addresses are currently locked out.', 'cope-login' ); ?></p>
					<?php else : ?>
						<div class="copewp-table-wrap table-container">
							<table class="copewp-data-table" id="copewp-lockouts-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'IP Address', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Last Username', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Remaining', 'cope-login' ); ?></th>
										<th><?php esc_html_e( 'Action', 'cope-login' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $lockouts as $copewp_ip_hash => $copewp_entry ) : ?>
										<?php $copewp_mins = max( 1, (int) ceil( ( (int) $copewp_entry['until'] - time() ) / 60 ) ); ?>
										<tr data-ip-hash="<?php echo esc_attr( $copewp_ip_hash ); ?>">
											<td><code><?php echo esc_html( $copewp_entry['ip'] ); ?></code></td>
											<td><?php echo esc_html( ! empty( $copewp_entry['last_user'] ) ? $copewp_entry['last_user'] : '-' ); ?></td>
											<td>
												<?php
												printf(
													/* translators: %d: Minutes remaining. */
													esc_html__( '%d min', 'cope-login' ),
													(int) $copewp_mins
												);
												?>
											</td>
											<td>
												<button type="button" class="button button-secondary copewp-unlock-ip" data-hash="<?php echo esc_attr( $copewp_ip_hash ); ?>">
													<?php esc_html_e( 'Unlock', 'cope-login' ); ?>
												</button>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<p style="margin-top: 12px;">
								<button type="button" class="button button-link-delete copewp-unlock-ip" data-hash="all">
									<?php esc_html_e( 'Unlock All IPs', 'cope-login' ); ?>
								</button>
							</p>
						</div>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>

	<!-- Anti-Enumeration & Endpoint Hardening -->
	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-privacy"></span>
			<h3><?php esc_html_e( 'Anti-Enumeration & Endpoint Hardening', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-setting-list">
				<div class="copewp-setting-row">
					<div class="copewp-setting-row__info">
						<label class="copewp-setting-row__title" for="generic_login_errors"><?php esc_html_e( 'Use generic login error messages', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Hides whether an entered username or email exists on failed logins.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-setting-row__control copewp-switch-field">
						<input type="checkbox" id="generic_login_errors" name="cope_login_security_options[generic_login_errors]" value="1" <?php checked( $sec_opts['generic_login_errors'], true ); ?>>
					</div>
				</div>

				<div class="copewp-setting-row">
					<div class="copewp-setting-row__info">
						<label class="copewp-setting-row__title" for="block_author_enum"><?php esc_html_e( 'Block ?author=N username enumeration', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Redirects public ?author=1 scans to the homepage so author slugs are not exposed.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-setting-row__control copewp-switch-field">
						<input type="checkbox" id="block_author_enum" name="cope_login_security_options[block_author_enum]" value="1" <?php checked( $sec_opts['block_author_enum'], true ); ?>>
					</div>
				</div>

				<div class="copewp-setting-row">
					<div class="copewp-setting-row__info">
						<label class="copewp-setting-row__title" for="block_rest_users"><?php esc_html_e( 'Restrict unauthenticated REST /wp/v2/users endpoint', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Prevents anonymous visitors from listing usernames via the REST API while keeping logged-in admin/editor requests working.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-setting-row__control copewp-switch-field">
						<input type="checkbox" id="block_rest_users" name="cope_login_security_options[block_rest_users]" value="1" <?php checked( $sec_opts['block_rest_users'], true ); ?>>
					</div>
				</div>

				<div class="copewp-setting-row">
					<div class="copewp-setting-row__info">
						<label class="copewp-setting-row__title" for="disable_xmlrpc_auth"><?php esc_html_e( 'Disable XML-RPC authentication & multicall brute-force', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Blocks bots from bypassing your custom login URL via xmlrpc.php (disable only if you do not rely on Jetpack or legacy XML-RPC clients).', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-setting-row__control copewp-switch-field">
						<input type="checkbox" id="disable_xmlrpc_auth" name="cope_login_security_options[disable_xmlrpc_auth]" value="1" <?php checked( $sec_opts['disable_xmlrpc_auth'], true ); ?>>
					</div>
				</div>

				<div class="copewp-setting-row">
					<div class="copewp-setting-row__info">
						<label class="copewp-setting-row__title" for="disable_app_passwords"><?php esc_html_e( 'Disable WordPress Application Passwords', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Turns off Application Passwords if external REST API integrations are not used.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-setting-row__control copewp-switch-field">
						<input type="checkbox" id="disable_app_passwords" name="cope_login_security_options[disable_app_passwords]" value="1" <?php checked( $sec_opts['disable_app_passwords'], true ); ?>>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Bot Protection -->
	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-lock"></span>
			<h3><?php esc_html_e( 'Bot Protection (Cloudflare Turnstile & Honeypot)', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-customizer-section">
				<div class="copewp-setting-list">
					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="enable_honeypot"><?php esc_html_e( 'Enable Hidden Honeypot Field', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'Zero-config hidden trap field on Login, Lost Password, and Registration forms to reject naive auto-fill bots.', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control copewp-switch-field">
							<input type="checkbox" id="enable_honeypot" name="cope_login_security_options[enable_honeypot]" value="1" <?php checked( $sec_opts['enable_honeypot'], true ); ?>>
						</div>
					</div>

					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="enable_turnstile"><?php esc_html_e( 'Enable Cloudflare Turnstile Verification', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'Requires both Site Key and Secret Key below before enforcing checks.', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control copewp-switch-field">
							<input type="checkbox" id="enable_turnstile" name="cope_login_security_options[enable_turnstile]" value="1" <?php checked( $sec_opts['enable_turnstile'], true ); ?>>
						</div>
					</div>
				</div>

				<div class="copewp-field-row-grid">
					<div class="copewp-field-group">
						<label for="turnstile_site_key"><?php esc_html_e( 'Turnstile Site Key', 'cope-login' ); ?></label>
						<input type="text" id="turnstile_site_key" name="cope_login_security_options[turnstile_site_key]" value="<?php echo esc_attr( $sec_opts['turnstile_site_key'] ); ?>" class="copewp-input-clean" placeholder="0x4AAAAAAA...">
					</div>
					<div class="copewp-field-group">
						<label for="turnstile_secret_key"><?php esc_html_e( 'Turnstile Secret Key', 'cope-login' ); ?></label>
						<input type="text" id="turnstile_secret_key" name="cope_login_security_options[turnstile_secret_key]" value="<?php echo esc_attr( $sec_opts['turnstile_secret_key'] ); ?>" class="copewp-input-clean copewp-mono" autocomplete="off" placeholder="0x4AAAAAAA...">
					</div>
					<div class="copewp-field-group">
						<label for="turnstile_theme"><?php esc_html_e( 'Widget Theme', 'cope-login' ); ?></label>
						<select id="turnstile_theme" name="cope_login_security_options[turnstile_theme]">
							<option value="auto" <?php selected( $sec_opts['turnstile_theme'], 'auto' ); ?>><?php esc_html_e( 'Auto', 'cope-login' ); ?></option>
							<option value="light" <?php selected( $sec_opts['turnstile_theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'cope-login' ); ?></option>
							<option value="dark" <?php selected( $sec_opts['turnstile_theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'cope-login' ); ?></option>
						</select>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Passwordless Authentication (Magic Login & WebAuthn Passkeys) -->
	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-id"></span>
			<h3><?php esc_html_e( 'Passwordless Login — Magic Links & Passkeys (WebAuthn)', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-customizer-section">
				<div class="copewp-setting-list">
					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="enable_magic_login"><?php esc_html_e( 'Enable Magic Login Links', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'Allow users on your custom login screen to request a single-use, HMAC-signed sign-in link via email (rate-limited and enumeration-safe).', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control copewp-switch-field">
							<input type="checkbox" id="enable_magic_login" name="cope_login_security_options[enable_magic_login]" value="1" <?php checked( $sec_opts['enable_magic_login'], true ); ?>>
						</div>
					</div>

					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="magic_link_ttl"><?php esc_html_e( 'Magic Link Lifetime', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'How long a single-use Magic Login email link stays valid before expiring (5–60 minutes).', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control">
							<div class="mk-sec-input-group-compact copewp-compact-width">
								<input type="number" id="magic_link_ttl" name="cope_login_security_options[magic_link_ttl]" min="5" max="60" value="<?php echo esc_attr( $sec_opts['magic_link_ttl'] ); ?>">
								<span class="mk-sec-input-group__suffix"><?php esc_html_e( 'min', 'cope-login' ); ?></span>
							</div>
						</div>
					</div>

					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="enable_passkeys"><?php esc_html_e( 'Enable WebAuthn Passkeys (FIDO2)', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'Allow users to register Touch ID, Face ID, Windows Hello, or hardware security keys in their Profile and sign in passwordlessly (requires HTTPS or localhost).', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control copewp-switch-field">
							<input type="checkbox" id="enable_passkeys" name="cope_login_security_options[enable_passkeys]" value="1" <?php checked( $sec_opts['enable_passkeys'], true ); ?>>
						</div>
					</div>
				</div>

				<div class="copewp-field-row copewp-field-row--divided">
					<div class="copewp-field-label">
						<label><?php esc_html_e( 'Enforce Passkey Policy (Enrolled Users)', 'cope-login' ); ?></label>
						<p class="description"><?php esc_html_e( 'Users in selected roles who have registered at least one Passkey must sign in with their Passkey or a single-use recovery code instead of a password.', 'cope-login' ); ?></p>
					</div>
					<div class="copewp-role-pills" role="group" aria-label="<?php esc_attr_e( 'Enforce Passkey Policy Roles', 'cope-login' ); ?>">
						<?php
						$copewp_req_roles = isset( $sec_opts['passkey_required_roles'] ) && is_array( $sec_opts['passkey_required_roles'] ) ? $sec_opts['passkey_required_roles'] : array();
						foreach ( $roles as $copewp_r_slug => $copewp_r_name ) :
							?>
							<label class="copewp-role-pill">
								<input type="checkbox" name="cope_login_security_options[passkey_required_roles][]" value="<?php echo esc_attr( $copewp_r_slug ); ?>" <?php checked( in_array( $copewp_r_slug, $copewp_req_roles, true ), true ); ?>>
								<span><?php echo esc_html( translate_user_role( $copewp_r_name ) ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		</div>
	</div>

	<!-- Role Redirects & Smart Bookmark Cookie -->
	<div class="copewp-card">
		<div class="copewp-card-header">
			<span class="dashicons dashicons-randomize"></span>
			<h3><?php esc_html_e( 'Role-Based Redirects & Bookmark Convenience', 'cope-login' ); ?></h3>
		</div>
		<div class="copewp-card-body">
			<div class="copewp-customizer-section">
				<div class="copewp-setting-list">
					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="smart_bookmark_cookie"><?php esc_html_e( 'Smart Admin Bookmark Cookie', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'Send previously logged-in browsers hitting /wp-admin/ to your custom login URL.', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control copewp-switch-field">
							<input type="checkbox" id="smart_bookmark_cookie" name="cope_login_security_options[smart_bookmark_cookie]" value="1" <?php checked( $sec_opts['smart_bookmark_cookie'], true ); ?>>
						</div>
					</div>

					<div class="copewp-setting-row">
						<div class="copewp-setting-row__info">
							<label class="copewp-setting-row__title" for="override_redirect_to"><?php esc_html_e( 'Override Redirect Priority', 'cope-login' ); ?></label>
							<p class="description"><?php esc_html_e( 'Enforce role-based redirects even when an explicit redirect_to query parameter is present.', 'cope-login' ); ?></p>
						</div>
						<div class="copewp-setting-row__control copewp-switch-field">
							<input type="checkbox" id="override_redirect_to" name="cope_login_security_options[override_redirect_to]" value="1" <?php checked( $sec_opts['override_redirect_to'], true ); ?>>
						</div>
					</div>
				</div>

				<div class="copewp-table-wrap table-container">
					<table class="copewp-data-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Role', 'cope-login' ); ?></th>
								<th><?php esc_html_e( 'Login Redirect (slug or URL)', 'cope-login' ); ?></th>
								<th><?php esc_html_e( 'Logout Redirect (slug or URL)', 'cope-login' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $roles as $copewp_role_slug => $copewp_role_name ) : ?>
								<?php
								$copewp_login_val  = isset( $sec_opts['role_login_redirects'][ $copewp_role_slug ] ) ? $sec_opts['role_login_redirects'][ $copewp_role_slug ] : '';
								$copewp_logout_val = isset( $sec_opts['role_logout_redirects'][ $copewp_role_slug ] ) ? $sec_opts['role_logout_redirects'][ $copewp_role_slug ] : '';
								?>
								<tr>
									<td><strong><?php echo esc_html( translate_user_role( $copewp_role_name ) ); ?></strong></td>
									<td>
										<input type="text" class="copewp-input-clean" name="cope_login_security_options[role_login_redirects][<?php echo esc_attr( $copewp_role_slug ); ?>]" value="<?php echo esc_attr( $copewp_login_val ); ?>" placeholder="/dashboard/">
									</td>
									<td>
										<input type="text" class="copewp-input-clean" name="cope_login_security_options[role_logout_redirects][<?php echo esc_attr( $copewp_role_slug ); ?>]" value="<?php echo esc_attr( $copewp_logout_val ); ?>" placeholder="/">
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
	</div>
</div><!-- #tab-security -->
