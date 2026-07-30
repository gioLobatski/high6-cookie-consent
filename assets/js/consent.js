/**
 * High6 Cookie Consent — frontend engine.
 *
 * Generates and manages the plugin's own first-party cookies:
 *   h6cc_consent            URL-encoded JSON {"v","id","ts","cats":{...}}
 *   h6cc_consent_{category} "yes" | "no" per-category convenience cookies
 *   h6cc_consent_id         anonymous UUID v4 for the consent record
 *
 * Also: banner/modal logic, script & iframe unblocking, Google Consent
 * Mode v2 updates and local consent logging. No external services.
 */
(function () {
	'use strict';

	var cfg = window.h6ccConfig;
	if (!cfg) {
		return;
	}

	var COOKIE_MAIN = cfg.cookie.main || 'h6cc_consent';
	var COOKIE_PREFIX = cfg.cookie.prefix || 'h6cc_consent_';
	var COOKIE_ID = cfg.cookie.id || 'h6cc_consent_id';

	/* ------------------------------------------------------------------ *
	 * Cookie helpers (generation + reading)
	 * ------------------------------------------------------------------ */

	function setCookie(name, value, days) {
		var parts = [name + '=' + encodeURIComponent(value)];
		var date = new Date();
		date.setTime(date.getTime() + days * 24 * 60 * 60 * 1000);
		parts.push('expires=' + date.toUTCString());
		parts.push('path=/');
		if (cfg.cookie.domain) {
			parts.push('domain=' + cfg.cookie.domain);
		}
		parts.push('SameSite=Lax');
		if (cfg.cookie.secure) {
			parts.push('Secure');
		}
		document.cookie = parts.join('; ');
	}

	function getCookie(name) {
		var match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '=([^;]*)'));
		return match ? decodeURIComponent(match[1]) : null;
	}

	function deleteCookie(name) {
		setCookie(name, '', -1);
	}

	function uuidv4() {
		if (window.crypto && window.crypto.randomUUID) {
			return window.crypto.randomUUID();
		}
		var bytes = new Uint8Array(16);
		if (window.crypto && window.crypto.getRandomValues) {
			window.crypto.getRandomValues(bytes);
		} else {
			for (var i = 0; i < 16; i++) {
				bytes[i] = Math.floor(Math.random() * 256);
			}
		}
		bytes[6] = (bytes[6] & 0x0f) | 0x40;
		bytes[8] = (bytes[8] & 0x3f) | 0x80;
		var hex = [];
		for (var j = 0; j < 16; j++) {
			hex.push((bytes[j] + 0x100).toString(16).substr(1));
		}
		return hex.slice(0, 4).join('') + '-' + hex.slice(4, 6).join('') + '-' + hex.slice(6, 8).join('') + '-' + hex.slice(8, 10).join('') + '-' + hex.slice(10, 16).join('');
	}

	/* ------------------------------------------------------------------ *
	 * Consent state
	 * ------------------------------------------------------------------ */

	function readConsent() {
		var raw = getCookie(COOKIE_MAIN);
		if (!raw) {
			return null;
		}
		var data;
		try {
			data = JSON.parse(raw);
		} catch (e) {
			return null;
		}
		if (!data || !data.cats || typeof data.cats !== 'object') {
			return null;
		}
		// Version bump invalidates stored consent (mirrors the Next.js module).
		if (String(data.v) !== String(cfg.version)) {
			return null;
		}
		// Expiry check on top of cookie expiry (defensive).
		if (data.ts) {
			var age = Date.now() - new Date(data.ts).getTime();
			if (isNaN(age) || age > cfg.expiryDays * 24 * 60 * 60 * 1000) {
				return null;
			}
		}
		return data;
	}

	function getConsentId() {
		var existing = getCookie(COOKIE_ID);
		if (existing && /^[a-zA-Z0-9-]{1,64}$/.test(existing)) {
			return existing;
		}
		return uuidv4();
	}

	/**
	 * Persist the visitor's choice: generates the plugin's own cookies.
	 *
	 * @param {Object} cats   Map of category slug => boolean.
	 * @param {string} action "accept_all" | "reject_all" | "custom".
	 */
	function saveConsent(cats, action) {
		var id = getConsentId();
		var payload = {
			v: String(cfg.version),
			id: id,
			ts: new Date().toISOString(),
			cats: {}
		};

		cfg.categories.forEach(function (cat) {
			var granted = cat.required ? true : !!cats[cat.slug];
			payload.cats[cat.slug] = granted;
			setCookie(COOKIE_PREFIX + cat.slug, granted ? 'yes' : 'no', cfg.expiryDays);
		});

		setCookie(COOKIE_MAIN, JSON.stringify(payload), cfg.expiryDays);
		setCookie(COOKIE_ID, id, cfg.expiryDays);

		updateConsentMode(payload.cats);
		logConsent(payload, action);
		dispatch('h6cc:consent', { consent: payload, action: action });

		return payload;
	}

	function dispatch(name, detail) {
		try {
			document.dispatchEvent(new CustomEvent(name, { detail: detail }));
		} catch (e) { /* older browsers */ }
	}

	/* ------------------------------------------------------------------ *
	 * Google Consent Mode v2
	 * ------------------------------------------------------------------ */

	function updateConsentMode(cats) {
		if (!cfg.gcmEnabled) {
			return;
		}
		window.dataLayer = window.dataLayer || [];
		function gtag() { window.dataLayer.push(arguments); }
		gtag('consent', 'update', {
			ad_storage: cats.marketing ? 'granted' : 'denied',
			ad_user_data: cats.marketing ? 'granted' : 'denied',
			ad_personalization: cats.marketing ? 'granted' : 'denied',
			analytics_storage: cats.analytics ? 'granted' : 'denied',
			functionality_storage: cats.preferences ? 'granted' : 'denied',
			personalization_storage: cats.preferences ? 'granted' : 'denied',
			security_storage: 'granted'
		});
	}

	/* ------------------------------------------------------------------ *
	 * Consent logging (local REST endpoint, no external service)
	 * ------------------------------------------------------------------ */

	function logConsent(payload, action) {
		if (!cfg.logConsent || !cfg.restUrl) {
			return;
		}
		var body = JSON.stringify({
			consent_id: payload.id,
			version: payload.v,
			action: action,
			categories: payload.cats,
			url: window.location.href
		});
		try {
			if (navigator.sendBeacon) {
				navigator.sendBeacon(cfg.restUrl, new Blob([body], { type: 'application/json' }));
			} else {
				var xhr = new XMLHttpRequest();
				xhr.open('POST', cfg.restUrl, true);
				xhr.setRequestHeader('Content-Type', 'application/json');
				xhr.send(body);
			}
		} catch (e) { /* logging must never break the page */ }
	}

	/* ------------------------------------------------------------------ *
	 * Script / iframe unblocking
	 * ------------------------------------------------------------------ */

	function unblockScripts(cats) {
		var blocked = document.querySelectorAll('script[type="text/plain"][data-h6cc-category]');
		Array.prototype.forEach.call(blocked, function (old) {
			var category = old.getAttribute('data-h6cc-category');
			if (!cats[category]) {
				return;
			}
			var fresh = document.createElement('script');
			// Copy attributes except our own markers and the neutralized type.
			Array.prototype.forEach.call(old.attributes, function (attr) {
				if (attr.name === 'type' || attr.name === 'data-h6cc-category' || attr.name === 'data-h6cc-src') {
					return;
				}
				fresh.setAttribute(attr.name, attr.value);
			});
			fresh.setAttribute('data-h6cc-unblocked', category);
			var src = old.getAttribute('data-h6cc-src');
			if (src) {
				fresh.src = src;
			} else {
				fresh.text = old.text || old.textContent || '';
			}
			old.parentNode.replaceChild(fresh, old);
		});
	}

	function unblockIframes(cats) {
		var blocked = document.querySelectorAll('iframe[data-h6cc-src][data-h6cc-category]');
		Array.prototype.forEach.call(blocked, function (frame) {
			var category = frame.getAttribute('data-h6cc-category');
			if (!cats[category]) {
				return;
			}
			frame.src = frame.getAttribute('data-h6cc-src');
			frame.removeAttribute('data-h6cc-src');
			frame.removeAttribute('data-h6cc-category');
			frame.style.display = '';
		});
		// Remove placeholders whose category is now granted.
		var placeholders = document.querySelectorAll('.h6cc-placeholder[data-h6cc-placeholder]');
		Array.prototype.forEach.call(placeholders, function (ph) {
			if (cats[ph.getAttribute('data-h6cc-placeholder')]) {
				ph.parentNode.removeChild(ph);
			}
		});
	}

	function applyConsent(cats) {
		unblockScripts(cats);
		unblockIframes(cats);
	}

	/* ------------------------------------------------------------------ *
	 * UI: banner, modal, toggles
	 * ------------------------------------------------------------------ */

	// Looked up in boot(): the banner/modal markup is printed at wp_footer,
	// so these must not be queried at script-execution time (the script may
	// load in <head>, before the elements exist).
	var banner = null;
	var modal = null;
	var revisit = null;

	function showBanner() {
		if (banner) { banner.hidden = false; }
		if (revisit) { revisit.hidden = true; }
	}

	function hideBanner() {
		if (banner) { banner.hidden = true; }
		if (revisit) { revisit.hidden = false; }
	}

	function openModal() {
		if (!modal) {
			return;
		}
		syncToggles();
		modal.hidden = false;
		document.documentElement.classList.add('h6cc-modal-open');
		var firstToggle = modal.querySelector('input[data-h6cc-category-toggle]');
		if (firstToggle) { firstToggle.focus(); }
	}

	function closeModal() {
		if (!modal) {
			return;
		}
		modal.hidden = true;
		document.documentElement.classList.remove('h6cc-modal-open');
	}

	// Reflect current consent (or defaults) in the modal switches.
	function syncToggles() {
		var current = readConsent();
		var toggles = document.querySelectorAll('input[data-h6cc-category-toggle]');
		Array.prototype.forEach.call(toggles, function (input) {
			var slug = input.getAttribute('data-h6cc-category-toggle');
			input.checked = current ? !!current.cats[slug] : false;
		});
	}

	function collectToggles() {
		var cats = {};
		var toggles = document.querySelectorAll('input[data-h6cc-category-toggle]');
		Array.prototype.forEach.call(toggles, function (input) {
			cats[input.getAttribute('data-h6cc-category-toggle')] = input.checked;
		});
		return cats;
	}

	function allCats(value) {
		var cats = {};
		cfg.categories.forEach(function (cat) {
			cats[cat.slug] = cat.required ? true : value;
		});
		return cats;
	}

	function finishChoice(payload, hadPrevious) {
		hideBanner();
		closeModal();
		if (hadPrevious && cfg.reloadOnChange) {
			// Reload so revoked scripts fully unload / new ones load server-side unblocked.
			window.location.reload();
			return;
		}
		applyConsent(payload.cats);
	}

	function handleAction(action, trigger) {
		var hadPrevious = null !== readConsent();
		switch (action) {
			case 'accept':
				finishChoice(saveConsent(allCats(true), 'accept_all'), hadPrevious);
				break;
			case 'reject':
				finishChoice(saveConsent(allCats(false), 'reject_all'), hadPrevious);
				break;
			case 'save':
				finishChoice(saveConsent(collectToggles(), 'custom'), hadPrevious);
				break;
			case 'customize':
				openModal();
				break;
			case 'close-modal':
				closeModal();
				// If no choice exists yet, keep the banner visible.
				if (!readConsent()) { showBanner(); }
				break;
		}
	}

	// Single delegated listener: works for banner, modal, revisit badge,
	// [h6cc_settings_link] shortcode and iframe placeholder buttons.
	document.addEventListener('click', function (event) {
		var actionEl = event.target.closest ? event.target.closest('[data-h6cc-action]') : null;
		if (actionEl) {
			event.preventDefault();
			handleAction(actionEl.getAttribute('data-h6cc-action'), actionEl);
			return;
		}
		var acceptEl = event.target.closest ? event.target.closest('[data-h6cc-accept-category]') : null;
		if (acceptEl) {
			event.preventDefault();
			var slug = acceptEl.getAttribute('data-h6cc-accept-category');
			var current = readConsent();
			var cats = current ? current.cats : allCats(false);
			cats[slug] = true;
			var payload = saveConsent(cats, 'custom');
			hideBanner();
			applyConsent(payload.cats);
		}
	});

	document.addEventListener('keydown', function (event) {
		if ('Escape' === event.key && modal && !modal.hidden) {
			handleAction('close-modal');
		}
	});

	/* ------------------------------------------------------------------ *
	 * Public API for theme/other plugins
	 * ------------------------------------------------------------------ */

	window.h6ccConsent = {
		get: readConsent,
		has: function (category) {
			if ('necessary' === category) { return true; }
			var consent = readConsent();
			return consent ? !!consent.cats[category] : false;
		},
		accept: function () { handleAction('accept'); },
		reject: function () { handleAction('reject'); },
		openPreferences: function () { handleAction('customize'); },
		withdraw: function () {
			// Wipe all plugin cookies and re-ask.
			deleteCookie(COOKIE_MAIN);
			deleteCookie(COOKIE_ID);
			cfg.categories.forEach(function (cat) {
				deleteCookie(COOKIE_PREFIX + cat.slug);
			});
			showBanner();
		}
	};

	/* ------------------------------------------------------------------ *
	 * Boot
	 * ------------------------------------------------------------------ */

	function boot() {
		banner = document.getElementById('h6cc-banner');
		modal = document.getElementById('h6cc-modal');
		revisit = document.getElementById('h6cc-revisit');

		var consent = readConsent();
		if (consent) {
			hideBanner();
			updateConsentMode(consent.cats);
			applyConsent(consent.cats);
		} else {
			showBanner();
		}
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
