(function () {
	'use strict';

	if (typeof copewpPasskeyVars === 'undefined') {
		return;
	}

	function b64uToBuf(b64u) {
		var pad = b64u.length % 4 ? '='.repeat(4 - (b64u.length % 4)) : '';
		var b64 = (b64u + pad).replace(/-/g, '+').replace(/_/g, '/');
		var bin = atob(b64);
		var buf = new Uint8Array(bin.length);
		for (var i = 0; i < bin.length; i++) {
			buf[i] = bin.charCodeAt(i);
		}
		return buf.buffer;
	}

	function bufToB64u(buf) {
		var bytes = new Uint8Array(buf);
		var bin = '';
		for (var i = 0; i < bytes.byteLength; i++) {
			bin += String.fromCharCode(bytes[i]);
		}
		return btoa(bin).replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
	}

	function setText(el, msg, isError) {
		if (!el) return;
		el.style.display = 'block';
		el.style.color = isError ? '#b91c1c' : '#334155';
		el.textContent = msg;
	}

	function postForm(action, fields) {
		var body = new FormData();
		body.append('action', action);
		Object.keys(fields).forEach(function (k) {
			body.append(k, fields[k]);
		});
		return fetch(copewpPasskeyVars.ajax_url, {
			method: 'POST',
			credentials: 'same-origin',
			body: body
		}).then(function (r) {
			return r.json();
		});
	}

	document.addEventListener('DOMContentLoaded', function () {
		// 1. Custom Login Page: Sign in with Passkey
		var loginBtn = document.getElementById('copewp-passkey-login-btn');
		var loginStatus = document.getElementById('copewp-passkey-login-status');

		if (loginBtn) {
			loginBtn.addEventListener('click', function () {
				if (!window.PublicKeyCredential || !navigator.credentials) {
					setText(loginStatus, copewpPasskeyVars.strings.unsupported, true);
					return;
				}
				if (!window.isSecureContext) {
					setText(loginStatus, copewpPasskeyVars.strings.httpsRequired, true);
					return;
				}

				loginBtn.disabled = true;
				setText(loginStatus, copewpPasskeyVars.strings.signingIn, false);

				postForm('copewp_passkey_login_begin', {
					_wpnonce: copewpPasskeyVars.login_nonce || ''
				})
					.then(function (res) {
						if (!res || !res.success) {
							throw new Error((res && res.data && res.data.message) || copewpPasskeyVars.strings.failed);
						}
						var opts = res.data.publicKey;
						opts.challenge = b64uToBuf(opts.challenge);
						opts.allowCredentials = (opts.allowCredentials || []).map(function (c) {
							c.id = b64uToBuf(c.id);
							return c;
						});

						return navigator.credentials.get({ publicKey: opts }).then(function (cred) {
							return postForm('copewp_passkey_login_verify', {
								_wpnonce: copewpPasskeyVars.login_nonce || '',
								challengeId: res.data.challengeId,
								credentialId: bufToB64u(cred.rawId),
								clientDataJSON: bufToB64u(cred.response.clientDataJSON),
								authenticatorData: bufToB64u(cred.response.authenticatorData),
								signature: bufToB64u(cred.response.signature)
							});
						});
					})
					.then(function (verifyRes) {
						if (!verifyRes || !verifyRes.success) {
							throw new Error((verifyRes && verifyRes.data && verifyRes.data.message) || copewpPasskeyVars.strings.failed);
						}
						window.location.href = verifyRes.data.redirect || '/wp-admin/';
					})
					.catch(function (err) {
						setText(loginStatus, (err && err.message) ? err.message : copewpPasskeyVars.strings.failed, true);
						loginBtn.disabled = false;
					});
			});
		}

		// 2. Profile Page: Register / Remove Passkeys & Regenerate Recovery Codes
		var regBtn = document.getElementById('copewp-register-passkey-btn');
		var profileStatus = document.getElementById('copewp-profile-passkey-status');
		var labelInput = document.getElementById('copewp-passkey-label');
		var recBox = document.getElementById('copewp-recovery-codes-box');
		var copyRecBtn = document.getElementById('copewp-copy-recovery-btn');

		if (regBtn) {
			regBtn.addEventListener('click', function () {
				if (!window.PublicKeyCredential || !navigator.credentials) {
					setText(profileStatus, copewpPasskeyVars.strings.unsupported, true);
					return;
				}
				if (!window.isSecureContext) {
					setText(profileStatus, copewpPasskeyVars.strings.httpsRequired, true);
					return;
				}

				regBtn.disabled = true;
				setText(profileStatus, copewpPasskeyVars.strings.registering, false);

				postForm('copewp_passkey_register_begin', {
					_wpnonce: copewpPasskeyVars.nonce
				})
					.then(function (res) {
						if (!res || !res.success) {
							throw new Error((res && res.data && res.data.message) || copewpPasskeyVars.strings.failed);
						}
						var pk = res.data.publicKey;
						pk.challenge = b64uToBuf(pk.challenge);
						pk.user.id = b64uToBuf(pk.user.id);
						pk.excludeCredentials = (pk.excludeCredentials || []).map(function (c) {
							c.id = b64uToBuf(c.id);
							return c;
						});

						return navigator.credentials.create({ publicKey: pk }).then(function (cred) {
							var labelVal = labelInput && labelInput.value.trim() ? labelInput.value.trim() : copewpPasskeyVars.strings.defaultLabel;
							return postForm('copewp_passkey_register_finish', {
								_wpnonce: copewpPasskeyVars.nonce,
								challengeId: res.data.challengeId,
								clientDataJSON: bufToB64u(cred.response.clientDataJSON),
								attestationObject: bufToB64u(cred.response.attestationObject),
								label: labelVal
							});
						});
					})
					.then(function (finRes) {
						if (!finRes || !finRes.success) {
							throw new Error((finRes && finRes.data && finRes.data.message) || copewpPasskeyVars.strings.failed);
						}
						setText(profileStatus, copewpPasskeyVars.strings.registered, false);
						if (recBox && finRes.data.recovery_codes && finRes.data.recovery_codes.length) {
							recBox.textContent = finRes.data.recovery_codes.join('\n');
							recBox.style.display = 'block';
							if (copyRecBtn) copyRecBtn.style.display = 'inline-block';
						}
						setTimeout(function () {
							if (!recBox || recBox.style.display === 'none') {
								window.location.reload();
							}
						}, 800);
					})
					.catch(function (err) {
						setText(profileStatus, (err && err.message) ? err.message : copewpPasskeyVars.strings.failed, true);
					})
					.finally(function () {
						regBtn.disabled = false;
					});
			});
		}

		document.querySelectorAll('.copewp-delete-passkey').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var userId = btn.getAttribute('data-user-id');
				var credId = btn.getAttribute('data-cred-id');
				postForm('copewp_passkey_delete', {
					_wpnonce: copewpPasskeyVars.nonce,
					userId: userId,
					credId: credId
				}).then(function (res) {
					if (res && res.success) {
						var li = btn.closest('li');
						if (li) li.remove();
					}
				});
			});
		});

		var regenBtn = document.getElementById('copewp-regen-recovery-btn');
		if (regenBtn) {
			regenBtn.addEventListener('click', function () {
				var userId = regenBtn.getAttribute('data-user-id');
				postForm('copewp_passkey_regen_recovery', {
					_wpnonce: copewpPasskeyVars.nonce,
					userId: userId
				}).then(function (res) {
					if (res && res.success && res.data && res.data.codes && recBox) {
						recBox.textContent = res.data.codes.join('\n');
						recBox.style.display = 'block';
						if (copyRecBtn) copyRecBtn.style.display = 'inline-block';
					}
				});
			});
		}

		if (copyRecBtn && recBox) {
			copyRecBtn.addEventListener('click', function () {
				if (navigator.clipboard && window.isSecureContext && recBox.textContent) {
					navigator.clipboard.writeText(recBox.textContent);
				}
			});
		}
	});
})();
