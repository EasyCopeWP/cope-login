class CopeLoginToast {
	static show(message, type) {
		const existing = document.querySelector('.copewp-toast');
		if (existing) existing.remove();

		const toast = document.createElement('div');
		toast.className = `copewp-toast copewp-toast-${type}`;
		toast.setAttribute('role', 'status');
		toast.setAttribute('aria-live', 'polite');

		const icon = document.createElement('span');
		icon.className = `dashicons dashicons-${type === 'success' ? 'yes' : 'warning'}`;

		const text = document.createElement('span');
		text.textContent = message;

		toast.appendChild(icon);
		toast.appendChild(text);
		document.body.appendChild(toast);

		setTimeout(() => toast.classList.add('active'), 10);
		setTimeout(() => {
			toast.classList.remove('active');
			setTimeout(() => toast.remove(), 250);
		}, 3000);
	}
}

class CopeLoginModal {
	constructor() {
		this.modal = document.getElementById('copewp-confirm-modal');
		this.messageEl = document.getElementById('copewp-modal-message');
		this.confirmBtn = document.getElementById('copewp-modal-confirm');
		this.cancelBtn = document.getElementById('copewp-modal-cancel');
		this.onConfirm = null;
		this.init();
	}

	init() {
		if (!this.modal) return;
		this.cancelBtn.addEventListener('click', () => this.close());
		this.modal.querySelectorAll('[data-close-modal]').forEach(el => {
			el.addEventListener('click', () => this.close());
		});
		this.confirmBtn.addEventListener('click', () => {
			const cb = this.onConfirm;
			this.close();
			if (typeof cb === 'function') cb();
		});
		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape' && !this.modal.hidden) {
				this.close();
			}
		});
	}

	open(message, callback) {
		if (!this.modal) return;
		this.messageEl.textContent = message;
		this.onConfirm = callback;
		this.modal.hidden = false;
		this.confirmBtn.focus();
	}

	close() {
		if (!this.modal) return;
		this.modal.hidden = true;
		this.onConfirm = null;
	}
}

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
		this.updatePreview();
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

class CopeLoginSaveHandler {
	constructor() {
		this.form = document.querySelector('#copewp-login-settings-wrap form.copewp-settings-form');
		this.saveBtn = document.getElementById('submit');
		this.dirtyBadge = document.getElementById('copewp-dirty-badge');
		this.initialSnapshot = '';
		this.init();
	}

	isSettingField(el) {
		if (!el || !el.name) return false;
		return el.name.startsWith('cope_login_') || el.name.startsWith('copewp_page_');
	}

	getSettingsSnapshot() {
		if (!this.form) return '';
		const parts = [];
		this.form.querySelectorAll('input, select, textarea').forEach(el => {
			if (!this.isSettingField(el)) return;
			const val = el.type === 'checkbox' || el.type === 'radio' ? (el.checked ? '1' : '0') : el.value;
			parts.push(`${el.name}=${val}`);
		});
		return parts.join('\n');
	}

	resetBaseline() {
		this.initialSnapshot = this.getSettingsSnapshot();
		this.setDirty(false);
	}

	refreshDirtyState(event) {
		if (event && event.target && !this.isSettingField(event.target)) {
			return;
		}
		this.setDirty(this.getSettingsSnapshot() !== this.initialSnapshot);
	}

	init() {
		if (!this.form) return;
		this.initialSnapshot = this.getSettingsSnapshot();
		this.setDirty(false);

		this.form.addEventListener('submit', (e) => this.handleSave(e));
		this.form.addEventListener('input', (e) => this.refreshDirtyState(e));
		this.form.addEventListener('change', (e) => this.refreshDirtyState(e));

		document.addEventListener('keydown', (e) => {
			if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') {
				if (this.saveBtn && !this.saveBtn.hidden && !this.saveBtn.disabled) {
					e.preventDefault();
					this.form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
				}
			}
		});
	}

	setDirty(dirty) {
		if (this.dirtyBadge) {
			this.dirtyBadge.hidden = !dirty;
		}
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
				this.resetBaseline();
				CopeLoginToast.show(data.data.message || 'Settings saved!', 'success');
				const activeUrlCode = document.getElementById('mk-current-login-url-text');
				if (activeUrlCode && data.data.login_url) {
					activeUrlCode.textContent = data.data.login_url;
					const copyBtn = document.getElementById('mk-copy-login-url');
					if (copyBtn) copyBtn.setAttribute('data-url', data.data.login_url);
				}
			} else {
				CopeLoginToast.show((data.data && data.data.message) ? data.data.message : 'Error saving settings.', 'error');
			}
		})
		.catch(() => {
			CopeLoginToast.show('Server error occurred.', 'error');
		})
		.finally(() => {
			this.saveBtn.value = originalBtnText;
			this.saveBtn.disabled = false;
		});
	}
}

class CopeLoginLivePreview {
	constructor() {
		this.stage = document.getElementById('copewp-live-preview-stage');
		this.wrap = document.getElementById('copewp-preview-login-wrap');
		this.logo = document.getElementById('copewp-preview-logo');
		this.tagline = document.getElementById('copewp-preview-tagline');
		this.form = document.getElementById('copewp-preview-form');
		this.btn = document.getElementById('copewp-preview-btn');
		this.links = document.getElementById('copewp-preview-links');
		this.footer = document.getElementById('copewp-preview-footer');
		this.tab = document.getElementById('tab-customization');
		this.init();
	}

	init() {
		if (!this.stage || !this.tab) return;
		this.tab.addEventListener('input', () => this.render());
		this.tab.addEventListener('change', () => this.render());
		this.render();
	}

	val(name, fallback) {
		const el = document.querySelector(`[name="cope_login_options[${name}]"]`);
		if (!el) return fallback;
		if (el.type === 'checkbox') return el.checked;
		return el.value !== '' ? el.value : fallback;
	}

	hexToRgba(hex, opacity) {
		const clean = String(hex || '#ffffff').replace('#', '');
		if (clean.length !== 3 && clean.length !== 6) return hex;
		const full = clean.length === 3 ? clean.split('').map(c => c + c).join('') : clean;
		const r = parseInt(full.slice(0, 2), 16);
		const g = parseInt(full.slice(2, 4), 16);
		const b = parseInt(full.slice(4, 6), 16);
		return `rgba(${r}, ${g}, ${b}, ${Math.max(0, Math.min(100, Number(opacity))) / 100})`;
	}

	render() {
		if (!this.stage) return;
		const fontStacks = {
			'modern-sans': 'ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif',
			'geometric': 'ui-rounded, "SF Pro Rounded", "Avenir Next", Avenir, "Segoe UI", sans-serif',
			'serif': 'ui-serif, Georgia, Cambria, "Times New Roman", Times, serif',
			'mono': 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace',
			'Inter': 'ui-sans-serif, system-ui, -apple-system, sans-serif',
			'Outfit': 'ui-rounded, "SF Pro Rounded", sans-serif',
			'Roboto': 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'
		};
		const shadows = {
			none: 'none',
			soft: '0 5px 15px rgba(0,0,0,0.03)',
			medium: '0 10px 25px rgba(0,0,0,0.05)',
			deep: '0 20px 50px rgba(0,0,0,0.1)'
		};

		const font = this.val('font_family', 'system');
		this.stage.style.fontFamily = fontStacks[font] || '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif';

		const bg = this.val('bg_color', '#f1f1f1');
		const bg2 = this.val('bg_color_2', '#f1f1f1');
		const gradDir = this.val('bg_gradient_dir', 'to bottom');
		const useGrad = this.val('bg_use_gradient', false);
		const bgImg = this.val('bg_image_url', '');

		this.stage.style.backgroundColor = bg;
		if (bgImg) {
			this.stage.style.backgroundImage = `url("${bgImg}")`;
		} else if (useGrad) {
			this.stage.style.backgroundImage = `linear-gradient(${gradDir}, ${bg}, ${bg2})`;
		} else {
			this.stage.style.backgroundImage = 'none';
		}

		const logoUrl = this.val('logo_url', '');
		const logoW = Math.min(220, Number(this.val('logo_width', 80)));
		const logoH = Math.min(120, Number(this.val('logo_height', 80)));
		const logoCenter = this.val('logo_center', true);
		if (logoUrl) {
			this.logo.style.display = 'block';
			this.logo.style.backgroundImage = `url("${logoUrl}")`;
			this.logo.style.width = `${logoW}px`;
			this.logo.style.height = `${logoH}px`;
			this.logo.style.margin = logoCenter ? '0 auto 14px' : '0 auto 14px 0';
		} else {
			this.logo.style.display = 'none';
		}

		const width = Number(this.val('form_width', 320));
		this.wrap.style.maxWidth = `${Math.min(420, Math.max(240, width))}px`;

		const formBg = this.val('form_bg_color', '#ffffff');
		const opacity = Number(this.val('form_opacity', 100));
		const blur = Number(this.val('form_blur', 0));
		const border = this.val('form_border_color', '#c3c4c7');
		const textCol = this.val('form_text_color', '#3c434a');
		const shadowKey = this.val('shadow_depth', 'medium');

		this.form.style.background = opacity < 100 ? this.hexToRgba(formBg, opacity) : formBg;
		this.form.style.borderColor = border;
		this.form.style.color = textCol;
		this.form.style.boxShadow = shadows[shadowKey] || shadows.medium;
		this.form.style.backdropFilter = blur > 0 ? `blur(${blur}px)` : 'none';

		const inputRadius = Number(this.val('input_border_radius', 4));
		this.form.querySelectorAll('.copewp-preview-input').forEach(inp => {
			inp.style.borderRadius = `${inputRadius}px`;
		});

		this.btn.textContent = this.val('btn_text', 'Log In');
		this.btn.style.background = this.val('btn_bg_color', '#2271b1');
		this.btn.style.color = this.val('btn_text_color', '#ffffff');
		this.btn.style.fontSize = `${Number(this.val('btn_font_size', 13))}px`;
		this.btn.style.borderRadius = `${Number(this.val('btn_border_radius', 3))}px`;
		this.btn.style.padding = `${Number(this.val('btn_padding_v', 0))}px ${Number(this.val('btn_padding_h', 12))}px`;
		this.btn.style.width = this.val('btn_full_width', false) ? '100%' : 'auto';

		this.links.style.color = textCol;

		const taglineText = this.val('tagline', '');
		if (taglineText.trim()) {
			this.tagline.textContent = taglineText;
			this.tagline.style.display = 'block';
		} else {
			this.tagline.style.display = 'none';
		}

		const footerText = this.val('footer_text', '');
		if (footerText.trim()) {
			this.footer.textContent = footerText;
			this.footer.style.display = 'block';
		} else {
			this.footer.style.display = 'none';
		}
	}
}

document.addEventListener('DOMContentLoaded', () => {
	const modal = new CopeLoginModal();
	new CopeLoginSlugHandler();
	const saveHandler = new CopeLoginSaveHandler();
	const livePreview = new CopeLoginLivePreview();

	// Tab switching
	const tabs = document.querySelectorAll('.nav-tab-wrapper .nav-tab');
	const contents = document.querySelectorAll('.copewp-tab-content');
	const submitBtn = document.getElementById('submit');

	tabs.forEach(tab => {
		tab.addEventListener('click', function (e) {
			const url = new URL(this.href);
			const tabName = url.searchParams.get('tab');

			if (url.pathname === window.location.pathname) {
				e.preventDefault();
				tabs.forEach(t => t.classList.remove('nav-tab-active'));
				this.classList.add('nav-tab-active');

				contents.forEach(c => c.classList.remove('active'));
				const targetContent = document.getElementById('tab-' + tabName);
				if (targetContent) {
					targetContent.classList.add('active');
				}

				if (submitBtn) {
					submitBtn.hidden = (tabName === 'whatsnew');
				}

				const hiddenTabInput = document.getElementById('copewp_active_tab');
				if (hiddenTabInput) hiddenTabInput.value = tabName;

				const refererInput = document.querySelector('input[name="_wp_http_referer"]');
				if (refererInput) {
					const refererUrl = new URL(refererInput.value, window.location.origin);
					refererUrl.searchParams.set('tab', tabName);
					refererInput.value = refererUrl.pathname + refererUrl.search;
				}

				window.history.pushState({}, '', this.href);
			}
		});
	});

	// Color picker initialization with live preview sync
	if (typeof jQuery !== 'undefined' && jQuery.fn.wpColorPicker) {
		jQuery('.copewp-color-picker').wpColorPicker({
			change: (event, ui) => {
				event.target.value = ui.color.toString();
				livePreview.render();
				saveHandler.refreshDirtyState();
			},
			clear: () => {
				setTimeout(() => {
					livePreview.render();
					saveHandler.refreshDirtyState();
				}, 20);
			}
		});
	}

	// Copy URL functionality
	const copyBtn = document.getElementById('mk-copy-login-url');
	if (copyBtn) {
		copyBtn.addEventListener('click', function () {
			const url = this.getAttribute('data-url');
			const originalNodes = Array.from(this.childNodes).map(n => n.cloneNode(true));
			const markCopied = () => {
				const icon = document.createElement('span');
				icon.className = 'dashicons dashicons-yes';
				this.replaceChildren(icon);
				this.classList.add('copied');
				setTimeout(() => {
					this.replaceChildren(...originalNodes.map(n => n.cloneNode(true)));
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

	// Per-target media uploaders
	const mediaUploaders = {};
	if (typeof jQuery !== 'undefined') {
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
						alt: ''
					})
				);
				button.text('Change');
				jQuery('.copewp-remove-media[data-target="' + target + '"]').removeClass('hidden');
				livePreview.render();
				saveHandler.refreshDirtyState();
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
			browseBtn.text(target.includes('logo') ? 'Upload Logo' : 'Upload Image');
			livePreview.render();
			saveHandler.refreshDirtyState();
		});
	}

	// Gradient field toggle
	const useGradient = document.querySelector('input[name="cope_login_options[bg_use_gradient]"]');
	if (useGradient) {
		const toggleGrad = () => {
			document.querySelectorAll('.copewp-gradient-field').forEach(el => {
				el.style.display = useGradient.checked ? 'grid' : 'none';
			});
			livePreview.render();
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

	// Quick design presets
	const presets = {
		'default': {
			bg_color: '#f1f1f1', bg_use_gradient: false, bg_color_2: '#f1f1f1',
			form_bg_color: '#ffffff', form_border_color: '#c3c4c7', form_text_color: '#3c434a',
			btn_bg_color: '#2271b1', btn_hover_bg_color: '#135e96', btn_text_color: '#ffffff',
			form_opacity: 100, form_blur: 0, btn_full_width: false, shadow_depth: 'medium', font_family: 'system'
		},
		'indigo-glass': {
			bg_color: '#0f172a', bg_use_gradient: true, bg_color_2: '#1e3a8a',
			form_bg_color: '#ffffff', form_border_color: '#e2e8f0', form_text_color: '#0f172a',
			btn_bg_color: '#2563eb', btn_hover_bg_color: '#1d4ed8', btn_text_color: '#ffffff',
			form_opacity: 92, form_blur: 10, btn_full_width: true, shadow_depth: 'deep', font_family: 'modern-sans'
		},
		'midnight-dark': {
			bg_color: '#09090b', bg_use_gradient: true, bg_color_2: '#18181b',
			form_bg_color: '#18181b', form_border_color: '#27272a', form_text_color: '#f4f4f5',
			btn_bg_color: '#f4f4f5', btn_hover_bg_color: '#d4d4d8', btn_text_color: '#09090b',
			form_opacity: 96, form_blur: 8, btn_full_width: true, shadow_depth: 'deep', font_family: 'modern-sans'
		},
		'minimal-slate': {
			bg_color: '#f8fafc', bg_use_gradient: false, bg_color_2: '#f8fafc',
			form_bg_color: '#ffffff', form_border_color: '#e2e8f0', form_text_color: '#0f172a',
			btn_bg_color: '#2563eb', btn_hover_bg_color: '#1d4ed8', btn_text_color: '#ffffff',
			form_opacity: 100, form_blur: 0, btn_full_width: true, shadow_depth: 'soft', font_family: 'modern-sans'
		}
	};

	const applyPresetValues = (data) => {
		Object.keys(data).forEach(key => {
			const el = document.querySelector(`[name="cope_login_options[${key}]"]`);
			if (!el) return;
			if (el.type === 'checkbox') {
				el.checked = !!data[key];
			} else {
				el.value = data[key];
				if (el.type === 'range' && el.nextElementSibling) {
					el.nextElementSibling.value = el.value + (el.getAttribute('data-unit') || '');
				}
				if (el.classList.contains('copewp-color-picker') && typeof jQuery !== 'undefined') {
					jQuery(el).wpColorPicker('color', data[key]);
				}
			}
		});
		if (useGradient) {
			document.querySelectorAll('.copewp-gradient-field').forEach(el => {
				el.style.display = useGradient.checked ? 'grid' : 'none';
			});
		}
		livePreview.render();
	};

	document.querySelectorAll('.copewp-apply-preset').forEach(btn => {
		btn.addEventListener('click', () => {
			const name = btn.getAttribute('data-preset');
			if (presets[name]) {
				applyPresetValues(presets[name]);
				saveHandler.setDirty(true);
				CopeLoginToast.show('Preset applied. Click Save Changes to persist.', 'success');
			}
		});
	});

	// Export JSON settings
	const exportBtn = document.getElementById('copewp-export-json');
	if (exportBtn) {
		exportBtn.addEventListener('click', () => {
			const payload = { cope_login_options: {} };
			document.querySelectorAll('[name^="cope_login_options["]').forEach(el => {
				const match = el.name.match(/^cope_login_options\[([^\]]+)\]$/);
				if (!match) return;
				payload.cope_login_options[match[1]] = el.type === 'checkbox' ? el.checked : el.value;
			});
			const blob = new Blob([JSON.stringify(payload, null, 2)], { type: 'application/json' });
			const url = URL.createObjectURL(blob);
			const a = document.createElement('a');
			a.href = url;
			a.download = 'cope-login-settings.json';
			a.click();
			URL.revokeObjectURL(url);
		});
	}

	// Import JSON settings
	const importFile = document.getElementById('copewp-import-file');
	if (importFile) {
		importFile.addEventListener('change', () => {
			const file = importFile.files && importFile.files[0];
			if (!file) return;
			const reader = new FileReader();
			reader.onload = () => {
				try {
					const parsed = JSON.parse(String(reader.result));
					if (!parsed || !parsed.cope_login_options) {
						CopeLoginToast.show('Invalid Cope Login JSON file.', 'error');
						return;
					}
					const formData = new FormData();
					formData.append('action', 'copewp_import_settings');
					formData.append('_wpnonce', copewp_vars.action_nonce);
					formData.append('payload', String(reader.result));
					fetch(copewp_vars.ajax_url || ajaxurl, { method: 'POST', body: formData })
						.then(r => r.json())
						.then(res => {
							if (res.success) {
								applyPresetValues(parsed.cope_login_options);
								saveHandler.resetBaseline();
								CopeLoginToast.show('Settings imported and saved.', 'success');
							} else {
								CopeLoginToast.show((res.data && res.data.message) || 'Import failed.', 'error');
							}
						})
						.catch(() => CopeLoginToast.show('Import request failed.', 'error'));
				} catch (err) {
					CopeLoginToast.show('Could not parse JSON file.', 'error');
				}
				importFile.value = '';
			};
			reader.readAsText(file);
		});
	}

	// Security: Unlock IP buttons
	document.querySelectorAll('.copewp-unlock-ip').forEach(btn => {
		btn.addEventListener('click', () => {
			const ipHash = btn.getAttribute('data-hash');
			const formData = new FormData();
			formData.append('action', 'copewp_unlock_ip');
			formData.append('_wpnonce', copewp_vars.action_nonce);
			formData.append('ip_hash', ipHash);

			fetch(copewp_vars.ajax_url || ajaxurl, { method: 'POST', body: formData })
				.then(r => r.json())
				.then(res => {
					if (res.success) {
						if (ipHash === 'all') {
							const tbl = document.getElementById('copewp-lockouts-table');
							if (tbl && tbl.parentElement) {
								const p = document.createElement('p');
								p.className = 'description';
								p.textContent = 'No IP addresses are currently locked out.';
								tbl.parentElement.replaceChildren(p);
							}
						} else {
							const row = document.querySelector(`tr[data-ip-hash="${ipHash}"]`);
							if (row) row.remove();
						}
						CopeLoginToast.show(res.data.message || 'Unlocked.', 'success');
					} else {
						CopeLoginToast.show((res.data && res.data.message) || 'Could not unlock IP.', 'error');
					}
				});
		});
	});

	// Activity Log client filter
	const auditFilter = document.getElementById('copewp-audit-filter');
	if (auditFilter) {
		auditFilter.addEventListener('change', () => {
			const val = auditFilter.value;
			document.querySelectorAll('#copewp-audit-table tbody tr').forEach(row => {
				row.style.display = (val === 'all' || row.getAttribute('data-event') === val) ? '' : 'none';
			});
		});
	}

	// Clear Audit Log (in-app confirm modal)
	const clearLogsBtn = document.getElementById('copewp-clear-logs');
	if (clearLogsBtn) {
		clearLogsBtn.addEventListener('click', () => {
			modal.open('Clear all recorded login and security activity events?', () => {
				const formData = new FormData();
				formData.append('action', 'copewp_clear_logs');
				formData.append('_wpnonce', copewp_vars.action_nonce);
				fetch(copewp_vars.ajax_url || ajaxurl, { method: 'POST', body: formData })
					.then(r => r.json())
					.then(res => {
						if (res.success) {
							const tbl = document.getElementById('copewp-audit-table');
							if (tbl && tbl.parentElement) {
								const p = document.createElement('p');
								p.className = 'description';
								p.textContent = 'No login or security events recorded yet.';
								tbl.parentElement.replaceChildren(p);
							}
							CopeLoginToast.show(res.data.message || 'Log cleared.', 'success');
						}
					});
			});
		});
	}

	// Terminate All Other Sessions (in-app confirm modal)
	const terminateBtn = document.getElementById('copewp-terminate-sessions');
	if (terminateBtn) {
		terminateBtn.addEventListener('click', () => {
			modal.open('Force-log out all other active user sessions across the site?', () => {
				const formData = new FormData();
				formData.append('action', 'copewp_terminate_sessions');
				formData.append('_wpnonce', copewp_vars.action_nonce);
				fetch(copewp_vars.ajax_url || ajaxurl, { method: 'POST', body: formData })
					.then(r => r.json())
					.then(res => {
						if (res.success) {
							CopeLoginToast.show(res.data.message || 'Sessions terminated.', 'success');
						} else {
							CopeLoginToast.show((res.data && res.data.message) || 'Failed to terminate sessions.', 'error');
						}
					});
			});
		});
	}

	// Temporary Access Links: Create & Revoke
	const createTempBtn = document.getElementById('copewp-create-temp-link');
	const tempBanner = document.getElementById('copewp-temp-link-banner');
	const tempUrlEl = document.getElementById('copewp-temp-link-url');
	const copyTempBtn = document.getElementById('copewp-copy-temp-url');
	const tempWrap = document.getElementById('copewp-temp-links-wrap');

	if (createTempBtn) {
		createTempBtn.addEventListener('click', () => {
			const labelEl = document.getElementById('copewp_temp_label');
			const roleEl = document.getElementById('copewp_temp_role');
			const hoursEl = document.getElementById('copewp_temp_hours');
			const usesEl = document.getElementById('copewp_temp_uses');

			const formData = new FormData();
			formData.append('action', 'copewp_create_temp_link');
			formData.append('_wpnonce', copewp_vars.action_nonce);
			formData.append('label', labelEl ? labelEl.value : '');
			formData.append('role', roleEl ? roleEl.value : 'editor');
			formData.append('hours', hoursEl ? hoursEl.value : '24');
			formData.append('max_uses', usesEl ? usesEl.value : '1');

			createTempBtn.disabled = true;
			fetch(copewp_vars.ajax_url || ajaxurl, { method: 'POST', body: formData })
				.then(r => r.json())
				.then(res => {
					if (!res || !res.success) {
						CopeLoginToast.show((res && res.data && res.data.message) || 'Could not create link.', 'error');
						return;
					}
					if (tempBanner && tempUrlEl) {
						tempUrlEl.textContent = res.data.url || '';
						tempBanner.hidden = false;
					}
					if (labelEl) labelEl.value = '';
					const totalEl = document.getElementById('copewp-temp-total-created');
					if (totalEl && typeof res.data.total_created !== 'undefined') {
						totalEl.textContent = String(res.data.total_created);
					}
					const byUserWrap = document.getElementById('copewp-temp-by-user-wrap');
					if (byUserWrap && res.data.by_user) {
						byUserWrap.textContent = '';
						Object.entries(res.data.by_user).forEach(([uname, ucount]) => {
							const b = document.createElement('span');
							b.className = 'copewp-badge copewp-badge--temp_link_created';
							b.textContent = `${uname}: ${ucount}`;
							byUserWrap.appendChild(b);
						});
					}
					if (tempWrap) {
						const emptyNote = document.getElementById('copewp-empty-temp-links');
						let tbl = document.getElementById('copewp-temp-links-table');
						if (!tbl) {
							if (emptyNote) emptyNote.remove();
							const wrapDiv = document.createElement('div');
							wrapDiv.className = 'copewp-table-wrap table-container';
							tbl = document.createElement('table');
							tbl.className = 'copewp-data-table';
							tbl.id = 'copewp-temp-links-table';
							const thead = document.createElement('thead');
							const hrow = document.createElement('tr');
							['Label', 'Role', 'Created By', 'Uses', 'Expires', 'Action'].forEach(txt => {
								const th = document.createElement('th');
								th.textContent = txt;
								hrow.appendChild(th);
							});
							thead.appendChild(hrow);
							tbl.appendChild(thead);
							tbl.appendChild(document.createElement('tbody'));
							wrapDiv.appendChild(tbl);
							tempWrap.appendChild(wrapDiv);
						}
						const tbody = tbl.querySelector('tbody');
						if (tbody) {
							const tr = document.createElement('tr');
							tr.setAttribute('data-link-id', res.data.link_id);
							const td1 = document.createElement('td');
							const st = document.createElement('strong');
							st.textContent = res.data.label || res.data.link_id;
							td1.appendChild(st);
							const td2 = document.createElement('td');
							td2.textContent = res.data.role || '-';
							const tdCreator = document.createElement('td');
							const crCode = document.createElement('code');
							crCode.textContent = res.data.created_by_login || '-';
							tdCreator.appendChild(crCode);
							const td3 = document.createElement('td');
							td3.textContent = `0 / ${Number(res.data.max_uses) || 1}`;
							const td4 = document.createElement('td');
							td4.textContent = res.data.expires_formatted || '-';
							const td5 = document.createElement('td');
							const revBtn = document.createElement('button');
							revBtn.type = 'button';
							revBtn.className = 'button button-link-delete copewp-revoke-temp';
							revBtn.setAttribute('data-link-id', res.data.link_id);
							revBtn.textContent = 'Revoke';
							td5.appendChild(revBtn);
							[td1, td2, tdCreator, td3, td4, td5].forEach(cell => tr.appendChild(cell));
							tbody.prepend(tr);
						}
					}
					const histWrap = document.getElementById('copewp-temp-history-wrap');
					if (histWrap) {
						const emptyHist = document.getElementById('copewp-empty-temp-history');
						let hTbl = document.getElementById('copewp-temp-history-table');
						if (!hTbl) {
							if (emptyHist) emptyHist.remove();
							const hDiv = document.createElement('div');
							hDiv.className = 'copewp-table-wrap table-container';
							hTbl = document.createElement('table');
							hTbl.className = 'copewp-data-table';
							hTbl.id = 'copewp-temp-history-table';
							const hThead = document.createElement('thead');
							const hRow = document.createElement('tr');
							['Created At', 'Created By', 'Recipient', 'Role', 'Limit'].forEach(txt => {
								const th = document.createElement('th');
								th.textContent = txt;
								hRow.appendChild(th);
							});
							hThead.appendChild(hRow);
							hTbl.appendChild(hThead);
							hTbl.appendChild(document.createElement('tbody'));
							hDiv.appendChild(hTbl);
							histWrap.appendChild(hDiv);
						}
						const hTbody = hTbl.querySelector('tbody');
						if (hTbody) {
							const hTr = document.createElement('tr');
							const hc1 = document.createElement('td');
							hc1.textContent = res.data.created_formatted || '-';
							const hc2 = document.createElement('td');
							const hCode = document.createElement('code');
							hCode.textContent = res.data.created_by_login || '-';
							hc2.appendChild(hCode);
							const hc3 = document.createElement('td');
							const hSt = document.createElement('strong');
							hSt.textContent = res.data.label || res.data.link_id;
							hc3.appendChild(hSt);
							const hc4 = document.createElement('td');
							hc4.textContent = res.data.role || '-';
							const hc5 = document.createElement('td');
							hc5.textContent = `${Number(res.data.hours) || 24}h / ${Number(res.data.max_uses) || 1}x`;
							[hc1, hc2, hc3, hc4, hc5].forEach(c => hTr.appendChild(c));
							hTbody.prepend(hTr);
						}
					}
					CopeLoginToast.show('Temporary access link created.', 'success');
				})
				.finally(() => {
					createTempBtn.disabled = false;
				});
		});
	}

	if (copyTempBtn && tempUrlEl) {
		copyTempBtn.addEventListener('click', () => {
			const url = tempUrlEl.textContent || '';
			if (!url) return;
			if (navigator.clipboard && window.isSecureContext) {
				navigator.clipboard.writeText(url).then(() => CopeLoginToast.show('Access link copied.', 'success'));
			}
		});
	}

	if (tempWrap) {
		tempWrap.addEventListener('click', (e) => {
			const btn = e.target.closest('.copewp-revoke-temp');
			if (!btn) return;
			const linkId = btn.getAttribute('data-link-id');
			modal.open('Revoke this temporary access link and log out its sessions?', () => {
				const formData = new FormData();
				formData.append('action', 'copewp_revoke_temp_link');
				formData.append('_wpnonce', copewp_vars.action_nonce);
				formData.append('link_id', linkId);
				fetch(copewp_vars.ajax_url || ajaxurl, { method: 'POST', body: formData })
					.then(r => r.json())
					.then(res => {
						if (res && res.success) {
							const row = Array.from(tempWrap.querySelectorAll('tr[data-link-id]')).find(r => r.getAttribute('data-link-id') === linkId);
							if (row) row.remove();
							CopeLoginToast.show(res.data.message || 'Revoked.', 'success');
						} else {
							CopeLoginToast.show((res && res.data && res.data.message) || 'Could not revoke link.', 'error');
						}
					});
			});
		});
	}
});
