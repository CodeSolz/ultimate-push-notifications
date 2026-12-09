/**
 * Click-to-chat button. One channel: the button opens it. Several: a small
 * panel lists them. Office hours are checked here, in the site's time zone,
 * so a cached page shows the right state; clicks are counted per channel.
 *
 * @since 1.7.0
 */
(function () {
	'use strict';

	var C = window.UPN_Chat;
	if (!C || !C.channels || !C.channels.length || document.getElementById('upn-chat')) { return; }

	var mobile = /Mobi|Android|iPhone|iPad|iPod/i.test(navigator.userAgent || '');
	if ((C.showOn === 'mobile' && !mobile) || (C.showOn === 'desktop' && mobile)) { return; }

	/** Minutes since midnight and weekday (0 = Sunday) in the site's zone. */
	function siteNow(tz) {
		var now = new Date();
		var off = /^([+-])(\d{2}):(\d{2})$/.exec(tz || '');
		if (off) {
			var mins = (off[1] === '-' ? -1 : 1) * (parseInt(off[2], 10) * 60 + parseInt(off[3], 10));
			var d = new Date(now.getTime() + mins * 60000);
			return { day: d.getUTCDay(), min: d.getUTCHours() * 60 + d.getUTCMinutes() };
		}
		try {
			var parts = new Intl.DateTimeFormat('en-US', { timeZone: tz, weekday: 'short', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(now);
			var o = {};
			parts.forEach(function (p) { o[p.type] = p.value; });
			return { day: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'].indexOf(o.weekday), min: (parseInt(o.hour, 10) % 24) * 60 + parseInt(o.minute, 10) };
		} catch (e) {
			return { day: now.getDay(), min: now.getHours() * 60 + now.getMinutes() };
		}
	}

	function toMin(hm) { var p = hm.split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1], 10); }

	/** Open now? A window past midnight (22:00–02:00) belongs to the day it starts. */
	function isOpen(h) {
		if (!h) { return true; }
		var n = siteNow(h.tz), from = toMin(h.from), to = toMin(h.to);
		if (from === to) { return h.days.indexOf(n.day) !== -1; }
		if (from < to) { return h.days.indexOf(n.day) !== -1 && n.min >= from && n.min < to; }
		var yesterday = (n.day + 6) % 7;
		return (h.days.indexOf(n.day) !== -1 && n.min >= from) || (h.days.indexOf(yesterday) !== -1 && n.min < to);
	}

	var open = isOpen(C.hours);
	if (!open && C.hours && C.hours.offline === 'hide') { return; }

	function track(type) {
		try {
			var body = new FormData();
			body.append('action', 'upn_ajax');
			body.append('cs_token', C.nonce);
			body.append('method', C.track);
			body.append('type', type);
			if (navigator.sendBeacon) { navigator.sendBeacon(C.ajaxUrl, body); } else { fetch(C.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }); }
		} catch (e) { /* counting is best effort */ }
	}

	var ICON = '<svg viewBox="0 0 24 24" width="28" height="28" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 3C6.5 3 2 6.9 2 11.7c0 2.6 1.3 4.9 3.4 6.5L4.6 21.6c-.1.4.3.7.7.5l3.8-1.9c.9.2 1.9.4 2.9.4 5.5 0 10-3.9 10-8.8S17.5 3 12 3z"/></svg>';

	var root = document.createElement('div');
	root.id = 'upn-chat';
	root.className = 'upn-chat upn-chat--' + C.position;
	root.style.setProperty('--upn-chat-color', C.color);

	function link(c) {
		var a = document.createElement('a');
		a.href = c.href;
		a.className = 'upn-chat__channel upn-chat__channel--' + c.type;
		if (/^https?:/i.test(c.href)) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
		a.textContent = c.label;
		a.addEventListener('click', function () { track(c.type); });
		return a;
	}

	var single = C.channels.length === 1 && open;
	var button;
	if (single) {
		button = link(C.channels[0]);
		button.className = 'upn-chat__button';
		button.setAttribute('aria-label', C.greeting || C.channels[0].label);
		button.innerHTML = ICON;
	} else {
		button = document.createElement('button');
		button.type = 'button';
		button.className = 'upn-chat__button';
		button.setAttribute('aria-label', C.i18n.open);
		button.setAttribute('aria-expanded', 'false');
		button.innerHTML = ICON;

		var panel = document.createElement('div');
		panel.className = 'upn-chat__panel';
		panel.hidden = true;
		var head = document.createElement('div'); head.className = 'upn-chat__head';
		var h = document.createElement('strong'); h.textContent = C.greeting; head.appendChild(h);
		var x = document.createElement('button'); x.type = 'button'; x.className = 'upn-chat__close'; x.setAttribute('aria-label', C.i18n.close); x.textContent = '×';
		head.appendChild(x);
		panel.appendChild(head);
		if (!open && C.hours) {
			var note = document.createElement('p'); note.className = 'upn-chat__note'; note.textContent = C.hours.text; panel.appendChild(note);
		}
		C.channels.forEach(function (c) { panel.appendChild(link(c)); });
		root.appendChild(panel);

		var toggle = function (show) {
			panel.hidden = !show;
			button.setAttribute('aria-expanded', show ? 'true' : 'false');
		};
		button.addEventListener('click', function () { toggle(panel.hidden); });
		x.addEventListener('click', function () { toggle(false); button.focus(); });
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) { toggle(false); button.focus(); } });
	}
	root.appendChild(button);

	// A greeting bubble next to the button, once per browser session.
	var seen = false;
	try { seen = window.sessionStorage.getItem('upn_chat_hi') === '1'; window.sessionStorage.setItem('upn_chat_hi', '1'); } catch (e) { seen = true; }
	if (!seen && C.greeting) {
		var bubble = document.createElement('div'); bubble.className = 'upn-chat__bubble'; bubble.textContent = C.greeting; bubble.setAttribute('aria-hidden', 'true');
		root.appendChild(bubble);
		window.setTimeout(function () { if (bubble.parentNode) { bubble.parentNode.removeChild(bubble); } }, 8000);
	}

	document.body.appendChild(root);

	// Make room for the push bell when both sit in the same corner.
	function stack() {
		var bell = document.getElementById('upn-bell');
		var corner = C.position === 'bottom-left' ? 'left' : 'right';
		if (bell && (bell.className || '').indexOf(corner) !== -1) { root.classList.add('upn-chat--stacked'); }
	}
	stack();
	window.setTimeout(stack, 2500);
})();
