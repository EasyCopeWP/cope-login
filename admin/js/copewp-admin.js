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
		xhr.send('action=copewp_check_slug&slug=' + encodeURIComponent(slug));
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
});
