class CopeLoginSlugHandler {
	constructor() {
		this.slugInput = document.getElementById('copewp_page_slug');
		this.preview = document.getElementById('copewp-login-url-preview');
		this.error = document.getElementById('copewp-slug-error');
		this.saveBtn = document.querySelector('#copewp-login-settings-wrap .copewp-fields form input[type="submit"]');
		this.home = this.preview?.getAttribute('data-home') || '';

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
			this.showError(localError);
			return;
		}

		this.checkRemoteSlug(slug, (isUsed) => {
			if (isUsed) {
				this.showError('This slug is already used by a page/post. Please choose a different one.');
				this.setButtonDisabled(true);
			} else {
				this.clearError();
				this.setButtonDisabled(false);
			}
		});
	}

	validateSlug(slug) {
		const invalids = ['wp-login', 'wp-admin', 'admin'];
		if (!slug) return 'Slug cannot be empty.';
		if (invalids.includes(slug.toLowerCase())) return 'This slug is not allowed.';
		if (!/^[a-z0-9\-]+$/.test(slug)) return 'Only lowercase letters, numbers, and hyphens are allowed.';
		return '';
	}

	checkRemoteSlug(slug, callback) {
		const xhr = new XMLHttpRequest();
		xhr.open('POST', ajaxurl, true);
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
		xhr.send('action=copewp_check_slug&slug=' + encodeURIComponent(slug) + '&_wpnonce=' + copewp_vars.ajax_nonce);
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
		}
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
				document.getElementById('tab-' + tabName).classList.add('active');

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

	// Media uploader logic
	let mediaUploader;
	jQuery('.copewp-browse-media').on('click', function (e) {
		e.preventDefault();
		const button = jQuery(this);
		const target = button.data('target');
		const title = button.data('title');
		const btnText = button.data('button');

		if (mediaUploader) {
			mediaUploader.open();
			return;
		}

		mediaUploader = wp.media({
			title: title,
			button: { text: btnText },
			multiple: false
		});

		mediaUploader.on('select', function () {
			const attachment = mediaUploader.state().get('selection').first().toJSON();
			jQuery('#' + target + '_id').val(attachment.id);
			jQuery('#' + target + '_url').val(attachment.url);
			jQuery('#' + target + '_preview').html('<img src="' + attachment.url + '" style="max-width: 200px; display: block; margin-bottom: 10px;">');
			button.text('Change');
			jQuery('.copewp-remove-media[data-target="' + target + '"]').removeClass('hidden');
		});

		mediaUploader.open();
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
		useGradient.addEventListener('change', function () {
			document.querySelectorAll('.copewp-gradient-field').forEach(el => {
				el.style.display = this.checked ? 'table-row' : 'none';
			});
		});
	}
});
