class CopeLoginSlugHandler {
	constructor() {
		this.slugInput = document.getElementById('copewp_page_slug');
		this.preview = document.getElementById('copewp-login-url-preview');
		this.error = document.getElementById('copewp-slug-error');
		this.saveBtn = document.querySelector('#copewp-login-settings-wrap form.copewp-settings-form input[type="submit"]');
		this.home = this.preview ? (this.preview.getAttribute('data-home') || '') : '';
		this.debounceTimer = null;

		this.init();
	}

	init() {
		if (!this.slugInput) return;
		this.slugInput.addEventListener('input', () => this.updatePreview());
		this.updatePreview(); // Trigger on page load
	}

	updatePreview() {
		const slug = this.slugInput.value.trim();
		const localError = this.validateSlug(slug);

		this.setPreview(slug);
		this.setButtonDisabled(!!localError);

		if (localError) {
			clearTimeout(this.debounceTimer);
			this.showError(localError);
			return;
		}

		clearTimeout(this.debounceTimer);
		this.debounceTimer = setTimeout(() => {
			this.checkRemoteSlug(slug, (isUsed) => {
				if (this.slugInput.value.trim() !== slug) {
					return;
				}
				if (isUsed) {
					this.showError('This slug is already used by a page/post. Please choose a different one.');
					this.setButtonDisabled(true);
				} else {
					this.clearError();
					this.setButtonDisabled(false);
				}
			});
		}, 250);
	}

	validateSlug(slug) {
		const invalids = ['wp-login', 'wp-admin', 'admin'];
		if (!slug) return 'Slug cannot be empty.';
		if (invalids.includes(slug.toLowerCase())) return 'This slug is not allowed.';
		if (!/^[a-z0-9\-]+$/.test(slug)) return 'Only lowercase letters, numbers, and hyphens are allowed.';
		return '';
	}

	checkRemoteSlug(slug, callback) {
		const endpoint = (typeof copewp_vars !== 'undefined' && copewp_vars.ajax_url) ? copewp_vars.ajax_url : ajaxurl;
		const xhr = new XMLHttpRequest();
		xhr.open('POST', endpoint, true);
		xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
		xhr.onload = () => {
			if (xhr.status === 200) {
				try {
					const response = JSON.parse(xhr.responseText);
					callback(response.success && response.data.used);
				} catch (e) {
					callback(false);
				}
			} else {
				callback(false);
			}
		};
		xhr.send('action=copewp_check_slug&slug=' + encodeURIComponent(slug) + '&_wpnonce=' + encodeURIComponent(copewp_vars.ajax_nonce));
	}

	setPreview(slug) {
		if (this.preview) {
			this.preview.textContent = this.home + (slug ? slug + '/' : '');
		}
	}

	showError(message) {
		if (this.error) {
			this.error.textContent = message;
			this.error.style.display = 'block';
		}
	}

	clearError() {
		if (this.error) {
			this.error.textContent = '';
			this.error.style.display = 'none';
		}
	}

	setButtonDisabled(disabled) {
		if (this.saveBtn) {
			this.saveBtn.disabled = disabled;
			this.saveBtn.style.opacity = disabled ? '0.5' : '1';
			this.saveBtn.style.cursor = disabled ? 'not-allowed' : 'pointer';
		}
	}
}

/**
 * Handles AJAX saving of the entire settings form.
 */
class CopeLoginSaveHandler {
	constructor() {
		this.form = document.querySelector('#copewp-login-settings-wrap form.copewp-settings-form');
		this.saveBtn = document.getElementById('submit');
		this.init();
	}

	init() {
		if (!this.form) return;
		this.form.addEventListener('submit', (e) => this.handleSave(e));
	}

	handleSave(e) {
		e.preventDefault();

		const originalBtnText = this.saveBtn.value;
		this.saveBtn.value = 'Saving...';
		this.saveBtn.disabled = true;

		const endpoint = (typeof copewp_vars !== 'undefined' && copewp_vars.ajax_url) ? copewp_vars.ajax_url : ajaxurl;
		const formData = new FormData(this.form);
		formData.append('action', 'copewp_save_settings');
		formData.append('_wpnonce', copewp_vars.save_nonce);

		fetch(endpoint, {
			method: 'POST',
			body: formData
		})
		.then(response => response.json())
		.then(data => {
			if (data.success) {
				this.showToast(data.data.message || 'Settings saved!', 'success');

				// Update Login URL Status box if it exists
				const activeUrlCode = document.getElementById('mk-current-login-url-text');
				if (activeUrlCode && data.data.login_url) {
					activeUrlCode.textContent = data.data.login_url;
					const copyBtn = document.getElementById('mk-copy-login-url');
					if (copyBtn) copyBtn.setAttribute('data-url', data.data.login_url);
				}
			} else {
				this.showToast((data.data && data.data.message) ? data.data.message : 'Error saving settings.', 'error');
			}
		})
		.catch(error => {
			console.error('Save error:', error);
			this.showToast('Server error occurred.', 'error');
		})
		.finally(() => {
			this.saveBtn.value = originalBtnText;
			this.saveBtn.disabled = false;
		});
	}

	showToast(message, type) {
		// Remove existing toast if any
		const existing = document.querySelector('.copewp-toast');
		if (existing) existing.remove();

		const toast = document.createElement('div');
		toast.className = `copewp-toast copewp-toast-${type}`;

		const icon = document.createElement('span');
		icon.className = `dashicons dashicons-${type === 'success' ? 'yes' : 'warning'}`;

		const text = document.createElement('span');
		text.textContent = message;

		toast.appendChild(icon);
		toast.appendChild(text);

		document.body.appendChild(toast);

		// Animate in
		setTimeout(() => toast.classList.add('active'), 10);

		// Remove after 3 seconds
		setTimeout(() => {
			toast.classList.remove('active');
			setTimeout(() => toast.remove(), 300);
		}, 3000);
	}
}

// Initialize on DOM load
document.addEventListener('DOMContentLoaded', () => {
	new CopeLoginSlugHandler();

	// Tab switching logic
	const tabs = document.querySelectorAll('.nav-tab-wrapper .nav-tab');
	const contents = document.querySelectorAll('.copewp-tab-content');

	tabs.forEach(tab => {
		tab.addEventListener('click', function (e) {
			const url = new URL(this.href);
			const tabName = url.searchParams.get('tab');

			// Only handle click if it's on the same page
			if (url.pathname === window.location.pathname) {
				e.preventDefault();

				tabs.forEach(t => t.classList.remove('nav-tab-active'));
				this.classList.add('nav-tab-active');

				contents.forEach(c => c.classList.remove('active'));
				const targetContent = document.getElementById('tab-' + tabName);
				if (targetContent) {
					targetContent.classList.add('active');
				}

				// Update hidden field
				const hiddenTabInput = document.getElementById('copewp_active_tab');
				if (hiddenTabInput) {
					hiddenTabInput.value = tabName;
				}

				const refererInput = document.querySelector('input[name="_wp_http_referer"]');
				if (refererInput) {
					const refererUrl = new URL(refererInput.value, window.location.origin);
					refererUrl.searchParams.set('tab', tabName);
					refererInput.value = refererUrl.pathname + refererUrl.search;
				}

				// Update URL without reloading
				window.history.pushState({}, '', this.href);
			}
		});
	});

	// Color picker initialization
	if (jQuery && jQuery.fn.wpColorPicker) {
		jQuery('.copewp-color-picker').wpColorPicker();
	}

	// Copy URL functionality
	const copyBtn = document.getElementById('mk-copy-login-url');
	if (copyBtn) {
		copyBtn.addEventListener('click', function () {
			const url = this.getAttribute('data-url');
			const originalHtml = this.innerHTML;
			const markCopied = () => {
				this.innerHTML = '<span class="dashicons dashicons-yes"></span>';
				this.classList.add('copied');
				setTimeout(() => {
					this.innerHTML = originalHtml;
					this.classList.remove('copied');
				}, 2000);
			};

			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(url).then(markCopied);
			} else {
				const tempInput = document.createElement('input');
				tempInput.value = url;
				document.body.appendChild(tempInput);
				tempInput.select();
				document.execCommand('copy');
				tempInput.remove();
				markCopied();
			}
		});
	}

	// Media uploader logic (per-target frame so Logo and Background uploaders stay isolated)
	const mediaUploaders = {};
	jQuery('.copewp-browse-media').on('click', function (e) {
		e.preventDefault();
		const button = jQuery(this);
		const target = button.data('target');
		const title = button.data('title');
		const btnText = button.data('button');

		if (mediaUploaders[target]) {
			mediaUploaders[target].open();
			return;
		}

		mediaUploaders[target] = wp.media({
			title: title,
			button: { text: btnText },
			multiple: false
		});

		mediaUploaders[target].on('select', function () {
			const attachment = mediaUploaders[target].state().get('selection').first().toJSON();
			jQuery('#' + target + '_id').val(attachment.id);
			jQuery('#' + target + '_url').val(attachment.url);
			jQuery('#' + target + '_preview').empty().append(
				jQuery('<img>', {
					src: attachment.url,
					style: 'max-width: 200px; display: block; margin-bottom: 10px;'
				})
			);
			button.text('Change');
			jQuery('.copewp-remove-media[data-target="' + target + '"]').removeClass('hidden');
		});

		mediaUploaders[target].open();
	});

	jQuery('.copewp-remove-media').on('click', function (e) {
		e.preventDefault();
		const target = jQuery(this).data('target');
		jQuery('#' + target + '_id').val('');
		jQuery('#' + target + '_url').val('');
		jQuery('#' + target + '_preview').empty();
		jQuery(this).addClass('hidden');

		const browseBtn = jQuery('.copewp-browse-media[data-target="' + target + '"]');
		if (target.includes('logo')) {
			browseBtn.text('Upload Logo');
		} else {
			browseBtn.text('Upload Image');
		}
	});

	// Gradient field toggling
	const useGradient = document.querySelector('input[name="cope_login_options[bg_use_gradient]"]');
	if (useGradient) {
		const toggleGrad = () => {
			document.querySelectorAll('.copewp-gradient-field').forEach(el => {
				el.style.display = useGradient.checked ? 'grid' : 'none';
			});
		};
		useGradient.addEventListener('change', toggleGrad);
		toggleGrad();
	}

	// Range slider live output bindings
	document.querySelectorAll('.copewp-range-group input[type="range"]').forEach(range => {
		range.addEventListener('input', function () {
			const unit = this.getAttribute('data-unit') || '';
			if (this.nextElementSibling) {
				this.nextElementSibling.value = this.value + unit;
			}
		});
	});

	// Initialize Save Handler
	new CopeLoginSaveHandler();
});
