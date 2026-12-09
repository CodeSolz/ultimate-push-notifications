/**
 * Ultimate Push Notifications — Web Push client.
 *
 * Plain script, no build step, no external SDK. Registers the root-scope
 * service worker on every page, but only asks for notification permission
 * when the user does something that means "yes": visiting Register My Device,
 * or clicking an element carrying data-upn-subscribe. Prompting cold on the
 * first page view burns the permission for good and trips Chrome's quiet-UI
 * heuristics, which is what the previous implementation did.
 *
 * Exposes window.UPN_WebPush.subscribe() / .unsubscribe() / .status() for
 * themes and other plugins.
 */
(function (window, document) {
	'use strict';

	var cfg = window.UPN_WebPush || null;
	if (!cfg || !cfg.publicKey || !cfg.swUrl) {
		return;
	}

	var supported = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
	// iPhone and iPad: push exists only once the site is on the Home Screen (iOS 16.4+), so an ordinary tab cannot subscribe.
	var isIOS = /iP(hone|ad|od)/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	var standalone = window.navigator.standalone === true || (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches);
	var needsInstall = isIOS && !standalone && !supported;

	function urlBase64ToUint8Array(base64String) {
		var padding = '='.repeat((4 - (base64String.length % 4)) % 4);
		var base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
		var raw = window.atob(base64);
		var out = new Uint8Array(raw.length);
		for (var i = 0; i < raw.length; ++i) { out[i] = raw.charCodeAt(i); }
		return out;
	}

	function post(method, fields) {
		var body = new FormData();
		body.append('action', 'upn_ajax');
		body.append('cs_token', cfg.nonce);
		body.append('method', method);
		Object.keys(fields || {}).forEach(function (k) { body.append(k, fields[k]); });
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (r) { return r.json(); });
	}

	function notify(json) {
		if (window.Swal && typeof window.Swal.fire === 'function') {
			window.Swal.fire({ title: json.title || '', text: json.text || '', icon: json.status ? 'success' : 'error', timer: 5000 });
		} else if (window.console) {
			(json.status ? console.log : console.warn)('[UPN] ' + (json.title || '') + ' ' + (json.text || ''));
		}
		document.dispatchEvent(new CustomEvent('upn:subscription', { detail: json }));
	}

	function register() {
		return navigator.serviceWorker.register(cfg.swUrl, { scope: '/' });
	}

	function saveToServer(subscription, migratedFrom) {
		var json = subscription.toJSON();
		var tz = '';
		try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
		var fields = {
			endpoint: json.endpoint,
			p256dh: json.keys && json.keys.p256dh ? json.keys.p256dh : '',
			auth: json.keys && json.keys.auth ? json.keys.auth : '',
			locale: navigator.language || '',
			timezone: tz,
			source: window.location.href
		};
		if (migratedFrom) { fields.migrated_from = migratedFrom; }
		return post(cfg.saveMethod, fields);
	}

	/** Was this subscription made with this site's key? (Unknown counts as yes.) */
	function sameKey(subscription) {
		var k = subscription && subscription.options && subscription.options.applicationServerKey;
		if (!k) { return true; }
		var a = new Uint8Array(k), b = urlBase64ToUint8Array(cfg.publicKey);
		if (a.length !== b.length) { return false; }
		for (var i = 0; i < a.length; i++) { if (a[i] !== b[i]) { return false; } }
		return true;
	}

	/**
	 * Switching from another push service: a browser that already allowed
	 * notifications for this site is moved to this site's own keys — the old
	 * service's subscription and worker removed, a new subscription made — with
	 * no prompt, because the permission is already granted. Once per browser.
	 */
	function migrate() {
		var m = cfg.migrate;
		if (!m || !m.enabled || !supported || Notification.permission !== 'granted' || !navigator.serviceWorker.getRegistrations) { return Promise.resolve(false); }
		if ((!cfg.loggedIn && !cfg.allowAnonymous) || storage('upn_migrated')) { return Promise.resolve(false); }
		return navigator.serviceWorker.getRegistrations().then(function (regs) {
			function script(r) { var w = r.active || r.waiting || r.installing; return w ? String(w.scriptURL || '') : ''; }
			var foreign = regs.filter(function (r) { var s = script(r); return s && s.indexOf('upn_sw=1') === -1; });
			if (!foreign.length) { return false; }
			var provider = 'other';
			foreign.forEach(function (r) {
				Object.keys(m.workers || {}).forEach(function (key) {
					if (provider === 'other') { try { if (new RegExp(m.workers[key], 'i').test(script(r))) { provider = key; } } catch (e) {} }
				});
			});
			return Promise.all(foreign.map(function (r) {
				return r.pushManager.getSubscription().then(function (sub) { return sub ? sub.unsubscribe() : true; }).catch(function () {}).then(function () { return r.unregister(); });
			})).then(register).then(function (registration) {
				return registration.pushManager.getSubscription().then(function (existing) {
					if (existing && !sameKey(existing)) { return existing.unsubscribe().then(function () { return null; }); }
					return existing;
				}).then(function (existing) {
					return existing || registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(cfg.publicKey) });
				});
			}).then(function (sub) {
				return saveToServer(sub, provider);
			}).then(function (json) {
				if (json && json.status) { storage('upn_migrated', provider); }
				document.dispatchEvent(new CustomEvent('upn:migrated', { detail: { provider: provider, ok: !!(json && json.status) } }));
				return true;
			});
		}).catch(function () { return false; });
	}

	var device = /Mobi|Android|iP(hone|od)/.test(navigator.userAgent) ? 'mobile' : 'desktop';

	/**
	 * Count one opt-in event: at most once per browser, event and day, so a
	 * refresh does not inflate the funnel and the server is not written to on
	 * every page view.
	 */
	function track(event) {
		var stats = (cfg.optin && cfg.optin.stats) || null;
		if (!stats) { return; }
		var key = 'upn_t_' + event + '_' + new Date().toISOString().slice(0, 10);
		if (storage(key)) { return; }
		storage(key, '1');
		post(stats.track, { event: event, device: device }).catch(function () {});
	}

	/**
	 * Ask for permission (if needed), subscribe, and record it on the server.
	 * Must be called from a user gesture to show the native prompt reliably.
	 *
	 * @param {Object} [opts] fromPrompt: count the browser's answer in the opt-in funnel.
	 */
	function subscribe(opts) {
		var fromPrompt = !!(opts && opts.fromPrompt);
		if (!supported) {
			var unsupported = { status: false, title: cfg.i18n.unsupportedTitle, text: cfg.i18n.unsupportedText };
			notify(unsupported);
			return Promise.resolve(unsupported);
		}
		if (!cfg.loggedIn && !cfg.allowAnonymous) {
			var login = { status: false, title: cfg.i18n.loginTitle, text: cfg.i18n.loginText };
			notify(login);
			return Promise.resolve(login);
		}

		return register().then(function (registration) {
			return Notification.requestPermission().then(function (permission) {
				if (fromPrompt) { track(permission === 'granted' ? 'granted' : 'denied'); }
				if (permission !== 'granted') {
					var denied = { status: false, title: cfg.i18n.deniedTitle, text: cfg.i18n.deniedText };
					notify(denied);
					return denied;
				}
				return registration.pushManager.getSubscription().then(function (existing) {
					if (existing) { return existing; }
					return registration.pushManager.subscribe({
						userVisibleOnly: true,
						applicationServerKey: urlBase64ToUint8Array(cfg.publicKey)
					});
				}).then(saveToServer).then(function (json) {
					notify(json);
					return json;
				});
			});
		}).catch(function (err) {
			var failed = { status: false, title: cfg.i18n.errorTitle, text: (err && err.message) ? err.message : String(err) };
			notify(failed);
			return failed;
		});
	}

	/**
	 * Unsubscribe this browser and tell the server.
	 */
	function unsubscribe() {
		if (!supported) { return Promise.resolve({ status: false }); }
		return navigator.serviceWorker.getRegistration('/').then(function (registration) {
			if (!registration) { return { status: true, title: '', text: '' }; }
			return registration.pushManager.getSubscription().then(function (subscription) {
				if (!subscription) { return { status: true, title: '', text: '' }; }
				var endpoint = subscription.endpoint;
				return subscription.unsubscribe().then(function () {
					return post(cfg.removeMethod, { endpoint: endpoint });
				});
			});
		}).then(function (json) { notify(json); return json; });
	}

	/**
	 * What state is this browser in? Resolves { supported, permission, subscribed }.
	 */
	function status() {
		if (!supported) { return Promise.resolve({ supported: false, permission: 'unsupported', subscribed: false }); }
		return navigator.serviceWorker.getRegistration('/').then(function (registration) {
			if (!registration) { return { supported: true, permission: Notification.permission, subscribed: false }; }
			return registration.pushManager.getSubscription().then(function (subscription) {
				return { supported: true, permission: Notification.permission, subscribed: !!subscription };
			});
		});
	}

	/*
	 * Silent sync on every page load: if this browser already holds a
	 * subscription, re-report it. Keeps last_seen fresh and reassigns the
	 * device when a different user logs in on the same browser. Never prompts.
	 */
	function syncExisting() {
		if (!supported || Notification.permission !== 'granted') { return; }
		if (!cfg.loggedIn && !cfg.allowAnonymous) { return; }
		register().then(function (registration) {
			return registration.pushManager.getSubscription();
		}).then(function (subscription) {
			if (subscription) { return saveToServer(subscription); }
		}).catch(function () {});
	}

	/* ------------------------------------------------------------------
	 * Opt-in surfaces: soft-ask prompt, floating bell, subscribe buttons.
	 * ---------------------------------------------------------------- */

	var optin = cfg.optin || {};

	function storage(key, value) {
		try {
			if (arguments.length === 1) { return window.localStorage.getItem(key); }
			window.localStorage.setItem(key, value);
		} catch (e) { return null; }
	}

	/** Update every subscribe button and the bell to reflect the real state. */
	function reflectState() {
		status().then(function (s) {
			var on = s.subscribed;
			document.querySelectorAll('[data-upn-subscribe]').forEach(function (b) {
				var label = on ? b.getAttribute('data-upn-label-on') : b.getAttribute('data-upn-label-off');
				if (label) { b.textContent = label; }
				b.setAttribute('data-upn-state', on ? 'on' : 'off');
				if (on) { b.setAttribute('data-upn-unsubscribe', ''); } else { b.removeAttribute('data-upn-unsubscribe'); }
			});
			var bell = document.getElementById('upn-bell');
			if (bell) {
				bell.classList.toggle('upn-bell--on', on);
				bell.setAttribute('aria-label', on ? optin.bell.labelOn : optin.bell.labelOff);
				bell.title = on ? optin.bell.labelOn : optin.bell.labelOff;
				if (on) { refreshInbox(); } else { setBadge(bell, 0); }
			}
		});
	}

	/**
	 * After someone turns notifications off themselves: one tap to say why.
	 * Counts only; nothing about the person is sent.
	 */
	function askWhy() {
		var f = optin.feedback;
		if (!f || !f.enabled || !optin.stats || document.getElementById('upn-why')) { return; }
		var box = document.createElement('div');
		box.id = 'upn-why';
		box.className = 'upn-prompt upn-prompt--bottom upn-why';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-label', f.title);
		var body = document.createElement('div'); body.className = 'upn-prompt__body';
		var title = document.createElement('p'); title.className = 'upn-prompt__title'; title.textContent = f.title;
		var actions = document.createElement('div'); actions.className = 'upn-prompt__actions';
		function close() { if (box.parentNode) { box.parentNode.removeChild(box); } }
		Object.keys(f.reasons || {}).forEach(function (key) {
			var b = document.createElement('button'); b.type = 'button'; b.className = 'upn-prompt__btn upn-why__reason'; b.textContent = f.reasons[key];
			b.addEventListener('click', function () {
				post(optin.stats.reason, { reason: key, device: device }).catch(function () {});
				actions.innerHTML = ''; title.textContent = f.thanks;
				window.setTimeout(close, 1800);
			});
			actions.appendChild(b);
		});
		var skip = document.createElement('button'); skip.type = 'button'; skip.className = 'upn-prompt__btn upn-prompt__btn--later'; skip.textContent = f.skip;
		skip.addEventListener('click', close);
		actions.appendChild(skip);
		body.appendChild(title); body.appendChild(actions); box.appendChild(body);
		document.body.appendChild(box);
	}

	/** An unsubscribe the visitor asked for (bell, button): then ask why. */
	function userUnsubscribe() {
		return unsubscribe().then(function (json) {
			reflectState();
			if (json && json.status !== false) { askWhy(); }
			return json;
		});
	}

	/* ---- The inbox: "what you missed", from the bell ---- */

	var inboxCache = null;

	function inboxOn() { return !!(cfg.inbox && cfg.inbox.enabled && cfg.inbox.feed); }

	function fetchInbox() {
		if (!inboxOn()) { return Promise.resolve([]); }
		if (inboxCache) { return Promise.resolve(inboxCache); }
		return fetch(cfg.inbox.feed, { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (j) {
			inboxCache = j && Array.isArray(j.items) ? j.items : [];
			return inboxCache;
		}).catch(function () { return []; });
	}

	function seenAt() { return parseInt(storage('upn_inbox_seen') || '0', 10); }

	/** The unread count on the bell, for a subscribed browser. */
	function refreshInbox() {
		var bell = document.getElementById('upn-bell');
		if (!bell || !inboxOn()) { return; }
		status().then(function (s) {
			if (!s.subscribed) { setBadge(bell, 0); return; }
			fetchInbox().then(function (items) {
				var since = seenAt();
				setBadge(bell, items.filter(function (i) { return i.time > since; }).length);
			});
		});
	}

	function setBadge(bell, n) {
		var b = bell.querySelector('.upn-bell__count');
		if (!n) { if (b) { b.parentNode.removeChild(b); } return; }
		if (!b) { b = document.createElement('span'); b.className = 'upn-bell__count'; bell.appendChild(b); }
		b.textContent = n > 9 ? '9+' : String(n);
	}

	function ago(t) {
		var i = cfg.inbox.i18n, s = Math.max(0, Math.floor(Date.now() / 1000) - t);
		if (s < 60) { return i.justNow; }
		if (s < 3600) { return i.min.replace('%d', Math.floor(s / 60)); }
		if (s < 86400) { return i.hour.replace('%d', Math.floor(s / 3600)); }
		return i.day.replace('%d', Math.floor(s / 86400));
	}

	/** Does an extension (Pro's preference centre) offer preferences? It says so by cancelling this event. */
	function hasPreferences() {
		return !document.dispatchEvent(new CustomEvent('upn:has-preferences', { cancelable: true }));
	}

	function closeInbox() {
		var p = document.getElementById('upn-inbox');
		if (p && p.parentNode) { p.parentNode.removeChild(p); }
		document.removeEventListener('keydown', onInboxKey);
		document.removeEventListener('click', onInboxOutside, true);
	}
	function onInboxKey(e) { if (e.key === 'Escape') { closeInbox(); } }
	function onInboxOutside(e) {
		var p = document.getElementById('upn-inbox'), bell = document.getElementById('upn-bell');
		if (p && !p.contains(e.target) && (!bell || !bell.contains(e.target))) { closeInbox(); }
	}

	function openInbox() {
		if (document.getElementById('upn-inbox')) { closeInbox(); return; }
		var i18n = cfg.inbox.i18n, bell = document.getElementById('upn-bell');
		var panel = document.createElement('div');
		panel.id = 'upn-inbox';
		panel.className = 'upn-inbox upn-inbox--panel upn-inbox--' + ((optin.bell && optin.bell.position) || 'bottom-right');
		panel.setAttribute('role', 'dialog');
		panel.setAttribute('aria-label', i18n.title);
		var head = document.createElement('div'); head.className = 'upn-inbox__head';
		var h = document.createElement('strong'); h.textContent = i18n.title;
		var x = document.createElement('button'); x.type = 'button'; x.className = 'upn-inbox__close'; x.setAttribute('aria-label', i18n.close); x.textContent = '×';
		x.addEventListener('click', closeInbox);
		head.appendChild(h); head.appendChild(x);
		var list = document.createElement('ul'); list.className = 'upn-inbox__list';
		var foot = document.createElement('div'); foot.className = 'upn-inbox__foot';
		if (hasPreferences()) {
			var prefs = document.createElement('button'); prefs.type = 'button'; prefs.className = 'upn-inbox__link'; prefs.textContent = i18n.prefs;
			prefs.addEventListener('click', function () {
				closeInbox();
				document.dispatchEvent(new CustomEvent('upn:bell-click', { cancelable: true, detail: { supported: true, permission: 'granted', subscribed: true } }));
			});
			foot.appendChild(prefs);
		}
		var off = document.createElement('button'); off.type = 'button'; off.className = 'upn-inbox__link'; off.textContent = i18n.off;
		off.addEventListener('click', function () { closeInbox(); userUnsubscribe(); });
		foot.appendChild(off);
		panel.appendChild(head); panel.appendChild(list); panel.appendChild(foot);
		document.body.appendChild(panel);

		fetchInbox().then(function (items) {
			var since = seenAt();
			if (!items.length) {
				var e = document.createElement('li'); e.className = 'upn-inbox__empty'; e.textContent = i18n.empty; list.appendChild(e);
			}
			// Categories (named by an extension such as Pro's preference centre): tabs once there are two.
			var cats = [];
			items.forEach(function (it) { if (it.category && cats.indexOf(it.category) === -1) { cats.push(it.category); } });
			if (cats.length > 1) {
				var tabs = document.createElement('div'); tabs.className = 'upn-inbox__tabs'; tabs.setAttribute('role', 'tablist');
				[''].concat(cats).forEach(function (c) {
					var tb = document.createElement('button'); tb.type = 'button'; tb.className = 'upn-inbox__tab' + (c === '' ? ' is-active' : ''); tb.textContent = c || i18n.all;
					tb.setAttribute('role', 'tab');
					tb.addEventListener('click', function () {
						Array.prototype.forEach.call(tabs.children, function (o) { o.classList.toggle('is-active', o === tb); });
						Array.prototype.forEach.call(list.children, function (li) { li.hidden = c !== '' && li.getAttribute('data-cat') !== c; });
					});
					tabs.appendChild(tb);
				});
				panel.insertBefore(tabs, list);
			}
			items.forEach(function (it) {
				var li = document.createElement('li'); li.className = 'upn-inbox__item' + (it.time > since ? ' is-new' : '') + (it.pinned ? ' upn-inbox__item--pinned' : '');
				li.setAttribute('data-cat', it.category || '');
				var a = document.createElement('a'); a.href = it.url;
				if (it.image) { var img = document.createElement('img'); img.className = 'upn-inbox__img'; img.src = it.image; img.alt = ''; img.loading = 'lazy'; a.appendChild(img); }
				var t = document.createElement('span'); t.className = 'upn-inbox__title';
				if (it.category) { var cg = document.createElement('span'); cg.className = 'upn-inbox__cat'; cg.textContent = it.category; t.appendChild(cg); }
				t.appendChild(document.createTextNode((it.pinned ? '📌 ' : '') + it.title));
				if (it.pinned) { t.title = i18n.pinned; }
				a.appendChild(t);
				if (it.body) { var b = document.createElement('span'); b.className = 'upn-inbox__body'; b.textContent = it.body; a.appendChild(b); }
				var w = document.createElement('span'); w.className = 'upn-inbox__time'; w.textContent = ago(it.time); a.appendChild(w);
				li.appendChild(a); list.appendChild(li);
			});
			storage('upn_inbox_seen', String(Math.floor(Date.now() / 1000)));
			if (bell) { setBadge(bell, 0); }
		});
		document.addEventListener('keydown', onInboxKey);
		window.setTimeout(function () { document.addEventListener('click', onInboxOutside, true); }, 0);
	}

	function renderBell() {
		if (!optin.bell || !optin.bell.enabled || document.getElementById('upn-bell')) { return; }
		var b = document.createElement('button');
		b.id = 'upn-bell';
		b.type = 'button';
		b.className = 'upn-bell upn-bell--' + (optin.bell.position || 'bottom-right');
		b.style.background = optin.bell.color || '#2271b1';
		b.setAttribute('aria-label', optin.bell.labelOff);
		b.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.7 21a2 2 0 0 1-3.4 0"/></svg>';
		b.addEventListener('click', function () {
			status().then(function (s) {
				// Subscribed: the bell opens the inbox (its footer reaches preferences and "turn off").
				if (s.subscribed && inboxOn()) { openInbox(); return; }
				// An extension (a preference centre) may take the click over: preventDefault() and nothing else happens.
				var ev = new CustomEvent('upn:bell-click', { cancelable: true, detail: s });
				if (!document.dispatchEvent(ev)) { return; }
				if (s.subscribed) { userUnsubscribe(); } else { subscribe().then(reflectState); }
			});
		});
		document.body.appendChild(b);
	}

	/** The soft-ask bar for an iPhone that has not added the site yet: how to, and a way to close it. */
	function renderInstallGuide() {
		if (document.getElementById('upn-prompt')) { return; }
		var p = optin.prompt, g = (cfg.pwa && cfg.pwa.ios) || {};
		var box = document.createElement('div');
		box.id = 'upn-prompt';
		box.className = 'upn-prompt upn-prompt--' + (p.position || 'bottom') + ' upn-prompt--install';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-label', g.title || '');
		var icon = document.createElement('div'); icon.className = 'upn-prompt__icon'; icon.textContent = '📲';
		var body = document.createElement('div'); body.className = 'upn-prompt__body';
		var title = document.createElement('p'); title.className = 'upn-prompt__title'; title.textContent = g.title || '';
		var text = document.createElement('p'); text.className = 'upn-prompt__text'; text.textContent = g.text || '';
		var actions = document.createElement('div'); actions.className = 'upn-prompt__actions';
		var ok = document.createElement('button'); ok.type = 'button'; ok.className = 'upn-prompt__btn upn-prompt__btn--later'; ok.textContent = g.ok || 'OK';
		ok.addEventListener('click', function () {
			if (box.parentNode) { box.parentNode.removeChild(box); }
			storage('upn_prompt_until', String(Date.now() + (p.dismissDays || 7) * 86400000));
		});
		actions.appendChild(ok); body.appendChild(title); body.appendChild(text); body.appendChild(actions);
		box.appendChild(icon); box.appendChild(body);
		document.body.appendChild(box);
		document.dispatchEvent(new CustomEvent('upn:install-guide-shown'));
	}

	function renderPrompt() {
		if (document.getElementById('upn-prompt')) { return; }
		var p = optin.prompt;
		var style = p.style || 'bar';
		var box = document.createElement('div');
		box.id = 'upn-prompt';
		box.className = 'upn-prompt upn-prompt--' + (p.position || 'bottom') + ' upn-prompt--style-' + style;
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-live', 'polite');
		box.setAttribute('aria-label', p.title);
		// Modal and full-screen sit on a backdrop; bar and card float on the page.
		var shell = box;
		if (style === 'modal' || style === 'fullscreen') {
			shell = document.createElement('div');
			shell.className = 'upn-overlay upn-overlay--' + style;
			box.setAttribute('aria-modal', 'true');
			shell.appendChild(box);
		}

		var icon = document.createElement('div'); icon.className = 'upn-prompt__icon'; icon.textContent = '🔔';
		var body = document.createElement('div'); body.className = 'upn-prompt__body';
		var title = document.createElement('p'); title.className = 'upn-prompt__title'; title.textContent = p.title;
		var text = document.createElement('p'); text.className = 'upn-prompt__text'; text.textContent = p.text;
		var actions = document.createElement('div'); actions.className = 'upn-prompt__actions';
		var allow = document.createElement('button'); allow.type = 'button'; allow.className = 'upn-prompt__btn upn-prompt__btn--allow'; allow.textContent = p.allow;
		var later = document.createElement('button'); later.type = 'button'; later.className = 'upn-prompt__btn upn-prompt__btn--later'; later.textContent = p.later;

		function close() { if (shell.parentNode) { shell.parentNode.removeChild(shell); } document.removeEventListener('keydown', onKey); }
		function dismiss() {
			close();
			track('dismissed');
			storage('upn_prompt_until', String(Date.now() + (p.dismissDays || 7) * 86400000));
		}
		function onKey(e) { if (e.key === 'Escape') { dismiss(); } }

		allow.addEventListener('click', function () {
			close();
			track('allow');
			// The click is the user gesture the native prompt needs.
			subscribe({ fromPrompt: true }).then(reflectState);
		});
		later.addEventListener('click', dismiss);
		document.addEventListener('keydown', onKey);
		if (shell !== box) {
			// A click on the backdrop is "not now".
			shell.addEventListener('click', function (e) { if (e.target === shell) { dismiss(); } });
		}

		actions.appendChild(allow); actions.appendChild(later);
		body.appendChild(title); body.appendChild(text); body.appendChild(actions);
		box.appendChild(icon); box.appendChild(body);
		document.body.appendChild(shell);
		if (shell !== box) { allow.focus(); }
		track('shown');
		document.dispatchEvent(new CustomEvent('upn:prompt-shown'));
	}

	/**
	 * Decide whether to show the soft-ask, and when.
	 *
	 * Never shown when: unsupported, already subscribed, permission already
	 * decided either way, dismissed within the window, or the page-view
	 * threshold has not been reached. Then waits for the delay and, if set,
	 * for the scroll depth.
	 */
	/**
	 * Does the prompt's country rule (Pro) allow this visitor? The country
	 * comes from upn/v1/country, once per tab session: pages are cached, so
	 * it cannot be printed into them. Unknown counts as "not listed".
	 */
	function countryAllows(rule) {
		if (!rule || !rule.url || !rule.list) { return Promise.resolve(true); }
		var cached = null;
		try { cached = window.sessionStorage.getItem('upn_country'); } catch (e) { /* storage blocked */ }
		var got = cached !== null ? Promise.resolve(cached) : fetch(rule.url, { credentials: 'omit', cache: 'no-store' })
			.then(function (res) { return res.ok ? res.json() : {}; })
			.then(function (j) {
				var c = j && typeof j.country === 'string' ? j.country : '';
				try { window.sessionStorage.setItem('upn_country', c); } catch (e) { /* storage blocked */ }
				return c;
			})
			.catch(function () { return ''; });
		return got.then(function (c) {
			var listed = c !== '' && rule.list.indexOf(c) !== -1;
			return rule.mode === 'only' ? listed : !listed;
		});
	}

	function maybePrompt() {
		var p = optin.prompt;
		var guide = needsInstall && cfg.pwa && cfg.pwa.enabled;
		if (!p || !p.enabled || (!supported && !guide)) { return; }
		if (supported && Notification.permission !== 'default') { return; }

		var until = parseInt(storage('upn_prompt_until') || '0', 10);
		if (until && Date.now() < until) { return; }

		var views = parseInt(storage('upn_pv') || '0', 10) + 1;
		storage('upn_pv', String(views));
		if (views < (p.pageviews || 1)) { return; }

		Promise.all([status(), countryAllows(p.countries)]).then(function (r) {
			var s = r[0];
			if (s.subscribed || !r[1]) { return; }

			var shown = false;
			function show() { if (shown) { return; } shown = true; if (guide) { renderInstallGuide(); } else { renderPrompt(); } }

			function armScroll() {
				if (!p.scroll) { show(); return; }
				function onScroll() {
					var h = document.documentElement;
					var pct = 100 * (window.scrollY || h.scrollTop) / Math.max(1, h.scrollHeight - h.clientHeight);
					if (pct >= p.scroll) { window.removeEventListener('scroll', onScroll); show(); }
				}
				window.addEventListener('scroll', onScroll, { passive: true });
				onScroll();
			}

			window.setTimeout(armScroll, (p.delay || 0) * 1000);

			// Exit intent (desktop): the pointer leaves through the top of the window, towards the tabs.
			if (p.exitIntent && device === 'desktop') {
				var onLeave = function (e) {
					if (e.clientY <= 0 && !e.relatedTarget) { document.removeEventListener('mouseout', onLeave); show(); }
				};
				document.addEventListener('mouseout', onLeave);
			}
		});
	}

	window.UPN_WebPush = window.UPN_WebPush || {};
	window.UPN_WebPush.subscribe = subscribe;
	window.UPN_WebPush.unsubscribe = unsubscribe;
	window.UPN_WebPush.status = status;
	window.UPN_WebPush.supported = supported;
	window.UPN_WebPush.needsInstall = needsInstall;
	window.UPN_WebPush.refresh = reflectState;
	// For extensions: call an allow-listed handler, and learn this browser's endpoint (null when not subscribed).
	window.UPN_WebPush.post = post;
	window.UPN_WebPush.endpoint = function () {
		if (!supported) { return Promise.resolve(null); }
		return navigator.serviceWorker.getRegistration('/').then(function (registration) {
			return registration ? registration.pushManager.getSubscription() : null;
		}).then(function (subscription) { return subscription ? subscription.endpoint : null; }).catch(function () { return null; });
	};

	document.addEventListener('click', function (event) {
		var el = event.target.closest ? event.target.closest('[data-upn-subscribe],[data-upn-unsubscribe]') : null;
		if (!el) { return; }
		event.preventDefault();
		if (el.hasAttribute('data-upn-unsubscribe')) { userUnsubscribe(); } else { subscribe().then(reflectState); }
	});

	/*
	 * "Notify me of replies by push" on the comment form: ticking it subscribes
	 * this browser (the tick is the gesture) and puts its endpoint in the form,
	 * so the server can tell this commenter about replies — account or not.
	 */
	document.addEventListener('change', function (event) {
		var box = event.target;
		if (!box || !box.matches || !box.matches('input[data-upn-reply]')) { return; }
		var field = box.form ? box.form.querySelector('input[name="upn_reply_endpoint"]') : null;
		if (!field) { return; }
		if (!box.checked) { field.value = ''; return; }
		status().then(function (s) {
			return s.subscribed ? s : subscribe();
		}).then(function () {
			return window.UPN_WebPush.endpoint();
		}).then(function (endpoint) {
			if (endpoint) { field.value = endpoint; reflectState(); return; }
			box.checked = false;
			var hint = box.form.querySelector('.upn-reply-hint');
			if (hint && optin.replies) { hint.textContent = optin.replies.needSubscribe; }
		});
	});

	function onReady() {
		renderBell();
		reflectState();
		if (cfg.autoSubscribe) {
			// The user navigated to "Register My Device" — that is the gesture.
			subscribe().then(reflectState);
		} else {
			// The switch from another service first: syncExisting() would otherwise take its worker's place with its subscription still attached.
			migrate().then(function () {
				syncExisting();
				maybePrompt();
				refreshInbox();
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', onReady);
	} else {
		onReady();
	}
})(window, document);
