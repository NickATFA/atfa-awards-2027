/*
 * ATFA Flooring Awards 2027: the entry form at /awards/enter/.
 *
 * Phone first. Four steps (category, details, photos or supporting files, confirm and submit), then a confirmation.
 * Answers save as they are typed. Photos are shrunk in the browser (3000 px, JPEG) before they upload, one at a
 * time, so ten photos go up quickly on mobile data. Everything the page needs arrives in data-boot (views/enter.php);
 * the server checks it all again (includes/entries.php).
 */
(function () {
	'use strict';

	var root = document.getElementById('ae-app');
	if (!root) { return; }
	var B = JSON.parse(root.getAttribute('data-boot') || '{}');
	var CATS = {};
	B.cats.forEach(function (c) { CATS[c.key] = c; });
	var STREAMS = [
		{ key: 'member', label: 'Member voted', sub: 'project categories', hint: 'Members rank their top three floors in each category. Australian and New Zealand projects only, not schools or learning environments. 5 to 10 photos.' },
		{ key: 'panel', label: 'Expert panel', sub: 'project categories', hint: 'Judged on difficulty and craft by an expert panel, not by votes. Overseas and school projects are allowed if you disclose them. 8 to 15 photos and a technical statement.' },
		{ key: 'excellence', label: 'Excellence', sub: 'categories', hint: 'Nominate a person, business or product with a nomination statement and supporting files. Judged by ATFA. One winner per category.' }
	];
	var STATES = {
		draft: ['Draft', 'st-draft'],
		submitted: ['Submitted', 'st-ok'],
		info: ['ATFA needs more information', 'st-info'],
		accepted: ['Accepted', 'st-ok'],
		rejected: ['Not accepted', 'st-no'],
		withdrawn: ['Withdrawn', 'st-off']
	};
	var MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

	var S = {
		view: 'home',
		entries: B.entries || [],
		counts: B.counts || {},
		entry: null,
		stream: null,
		cat: null,
		changing: false,
		dirty: {},
		saving: null,
		savedAt: 0,
		saveError: '',
		tried: false,
		queue: [],
		uploading: false,
		notice: '',
		confirm: ''
	};

	/* ------------------------------------------------------------------ helpers */

	function esc(s) {
		return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function $(sel, el) { return (el || root).querySelector(sel); }
	function $$(sel, el) { return [].slice.call((el || root).querySelectorAll(sel)); }
	function clock(ts) {
		var d = new Date(ts * 1000);
		var h = d.getHours(), m = d.getMinutes();
		return (h % 12 || 12) + ':' + (m < 10 ? '0' : '') + m + (h < 12 ? ' am' : ' pm');
	}
	function when(ts) {
		var d = new Date(ts * 1000), now = new Date();
		if (d.toDateString() === now.toDateString()) { return 'today ' + clock(ts); }
		return d.getDate() + ' ' + MONTHS[d.getMonth()].slice(0, 3) + ' ' + clock(ts);
	}
	function icon(name) {
		var p = {
			back: '<path d="M19 12H5"></path><path d="M12 19l-7-7 7-7"></path>',
			next: '<path d="M5 12h14"></path><path d="M12 5l7 7-7 7"></path>',
			left: '<path d="M15 18l-6-6 6-6"></path>',
			right: '<path d="M9 18l6-6-6-6"></path>',
			x: '<path d="M6 6l12 12M18 6L6 18"></path>',
			plus: '<path d="M12 5v14"></path><path d="M5 12h14"></path>',
			check: '<path d="M20 6L9 17l-5-5"></path>',
			camera: '<path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle>',
			file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><path d="M14 2v6h6"></path>'
		}[name];
		return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p + '</svg>';
	}
	function cat() { return S.entry ? CATS[S.entry.cat] : null; }
	function fieldsFor(key) { return B.fields[key] || []; }
	function isExcellence() { var c = cat(); return c && c.stream === 'excellence'; }
	function used(key) { return S.counts[key] || 0; }
	function isReq(f, vals) {
		if (f.req === true) { return true; }
		if (typeof f.req === 'string' && f.req.indexOf('if:') === 0) {
			var p = f.req.slice(3).split('=');
			return String(vals[p[0]] || '') === p[1];
		}
		if (typeof f.req === 'string' && f.req.indexOf('unless:') === 0) {
			return !vals[f.req.slice(7)];
		}
		return false;
	}
	function shown(f, vals) {
		if (!f.show) { return true; }
		var p = f.show.split('=');
		return String(vals[p[0]] || '') === p[1];
	}
	function locked() { return B.locked || ''; }
	function editable(e) {
		if (!e) { return false; }
		if (e.state === 'info') { return !locked() || B.phase === 'closed'; }
		return !locked() && (e.state === 'draft' || e.state === 'submitted');
	}
	function upsert(e) {
		var found = false;
		S.entries = S.entries.map(function (o) { if (o.id === e.id) { found = true; return e; } return o; });
		if (!found) { S.entries.unshift(e); }
	}

	/* ------------------------------------------------------------------ talking to the site */

	function api(path, opts) {
		opts = opts || {};
		var o = { method: opts.method || 'GET', headers: { 'X-WP-Nonce': B.nonce }, credentials: 'same-origin' };
		if (opts.body) { o.headers['Content-Type'] = 'application/json'; o.body = JSON.stringify(opts.body); }
		if (opts.keepalive) { o.keepalive = true; }
		return fetch(B.rest + path, o).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (j) {
				j = j || {};
				j.status = res.status;
				if (j.ok === undefined) { j.ok = res.ok; }
				if (!j.ok) { j.message = friendly(j, res.status); }
				return j;
			});
		}, function () {
			return { ok: false, status: 0, message: 'We couldn\'t reach the ATFA website. Check your connection and try again: your work so far is saved.' };
		});
	}
	function friendly(j, status) {
		if (status === 401 || j.code === 'rest_not_logged_in' || j.code === 'login') {
			return 'You\'ve been logged out. Log in again to carry on: your work so far is saved.';
		}
		if (j.code === 'rest_cookie_invalid_nonce') {
			return 'This page has been open a long time. Reload it to carry on: your work so far is saved.';
		}
		return j.message || ('Something went wrong (' + status + '). Please try again.');
	}
	function upload(path, field, blob, name, onProgress) {
		return new Promise(function (resolve) {
			var x = new XMLHttpRequest();
			x.open('POST', B.rest + path);
			x.setRequestHeader('X-WP-Nonce', B.nonce);
			x.withCredentials = true;
			x.upload.onprogress = function (ev) { if (ev.lengthComputable) { onProgress(ev.loaded / ev.total); } };
			x.onload = function () {
				var j;
				try { j = JSON.parse(x.responseText); } catch (err) { j = {}; }
				j.status = x.status;
				if (j.ok === undefined) { j.ok = x.status >= 200 && x.status < 300; }
				if (!j.ok) {
					j.message = x.status === 413 ? 'That file is too big for the website. Please make it smaller.' : friendly(j, x.status);
				}
				resolve(j);
			};
			x.onerror = function () { resolve({ ok: false, message: 'The upload didn\'t finish. Check your connection and try again.' }); };
			var fd = new FormData();
			fd.append(field, blob, name);
			x.send(fd);
		});
	}

	/**
	 * Shrinks a photo in the browser: at most 3000 px on the long edge, JPEG at 85%. The camera's location data and
	 * the rest of its metadata don't come across. Resolves with null if the browser can't read the file.
	 */
	function shrink(file) {
		return new Promise(function (resolve) {
			var url = URL.createObjectURL(file);
			var img = new Image();
			var done = function (v) { URL.revokeObjectURL(url); resolve(v); };
			img.onload = function () {
				try {
					var w = img.naturalWidth, h = img.naturalHeight;
					if (!w || !h) { return done(null); }
					var s = Math.min(1, 3000 / Math.max(w, h));
					var cw = Math.max(1, Math.round(w * s)), ch = Math.max(1, Math.round(h * s));
					var c = document.createElement('canvas');
					c.width = cw; c.height = ch;
					var ctx = c.getContext('2d');
					ctx.fillStyle = '#ffffff';
					ctx.fillRect(0, 0, cw, ch);
					ctx.imageSmoothingQuality = 'high';
					ctx.drawImage(img, 0, 0, cw, ch);
					c.toBlob(function (b) { done(b ? { blob: b, w: cw, h: ch } : null); }, 'image/jpeg', 0.85);
				} catch (err) { done(null); }
			};
			img.onerror = function () { done(null); };
			img.src = url;
		});
	}

	/* ------------------------------------------------------------------ saving answers */

	function status(text, cls) {
		var el = $('.ae-saved');
		if (el) { el.textContent = text; el.className = 'ae-saved' + (cls ? ' ' + cls : ''); }
	}
	function savedText() {
		if (!S.entry) { return ''; }
		if (S.saveError) { return S.saveError; }
		var t = S.savedAt || S.entry.updated;
		return (S.entry.state === 'draft' ? 'Draft saved ' : 'Saved ') + clock(t);
	}
	var timer = null;
	function setField(k, v) {
		if (!S.entry) { return; }
		S.entry.fields[k] = v;
		S.dirty[k] = v;
		S.saveError = '';
		status('Saving…');
		clearTimeout(timer);
		timer = setTimeout(flush, 700);
	}
	function flush() {
		clearTimeout(timer);
		if (S.saving) { return S.saving.then(flush); }
		var keys = Object.keys(S.dirty);
		if (!keys.length || !S.entry) { return Promise.resolve(true); }
		var send = S.dirty, id = S.entry.id;
		S.dirty = {};
		S.saving = api('entries/' + id, { method: 'POST', body: { fields: send } }).then(function (r) {
			S.saving = null;
			if (!r.ok) {
				if (!S.entry || S.entry.id !== id) { return false; }
				S.saveError = r.message;
				if (r.field) {
					// A submitted entry can't lose a required answer: the saved answer goes back in the box.
					S.entry.fields[r.field] = r.value;
					delete send[r.field];
					S.saveError = '';
					S.notice = r.message;
					render();
				}
				// Keep what was typed so nothing is lost, and say what happened.
				Object.keys(send).forEach(function (k) { if (!(k in S.dirty)) { S.dirty[k] = send[k]; } });
				if (S.saveError) { status(S.saveError, 'bad'); }
				return false;
			}
			if (S.entry && S.entry.id === r.entry.id) {
				var mine = S.entry.fields;
				S.entry = r.entry;
				// Answers typed while this was saving win over what came back.
				Object.keys(S.dirty).forEach(function (k) { r.entry.fields[k] = mine[k]; });
				upsert(S.entry);
			}
			S.savedAt = Math.floor(Date.now() / 1000);
			if (!Object.keys(S.dirty).length) { status(savedText(), 'ok'); }
			return Object.keys(S.dirty).length ? flush() : true;
		});
		return S.saving;
	}
	window.addEventListener('pagehide', function () {
		if (S.entry && Object.keys(S.dirty).length) {
			api('entries/' + S.entry.id, { method: 'POST', body: { fields: S.dirty }, keepalive: true });
		}
	});

	/* ------------------------------------------------------------------ moving around */

	function go(view, opts) {
		opts = opts || {};
		var before = flush();
		return before.then(function () {
			S.view = view;
			S.confirm = '';
			if (!opts.keepNotice) { S.notice = ''; }
			var hash = view === 'home' ? '' : (S.entry && view !== 'pick' ? '#e' + S.entry.id + '-' + view : '#' + view);
			if (!opts.replace && location.hash !== hash) {
				history.pushState({ view: view, id: S.entry ? S.entry.id : 0 }, '', hash || (location.pathname + location.search));
			} else if (opts.replace) {
				history.replaceState({ view: view, id: S.entry ? S.entry.id : 0 }, '', hash || (location.pathname + location.search));
			}
			render();
			var top = document.getElementById('ae');
			window.scrollTo(0, top ? Math.max(0, top.getBoundingClientRect().top + window.pageYOffset - 10) : 0);
			if (view === 'home') { window.scrollTo(0, 0); }
		});
	}
	window.addEventListener('popstate', function (ev) {
		var st = ev.state || {};
		var e = st.id ? S.entries.filter(function (o) { return o.id === st.id; })[0] : null;
		flush().then(function () {
			S.entry = e || (st.view === 'pick' ? S.entry : null);
			S.view = st.view || 'home';
			if (S.view !== 'home' && S.view !== 'pick' && !S.entry) { S.view = 'home'; }
			render();
		});
	});
	function openEntry(e, view) {
		S.dirty = {};
		S.entry = JSON.parse(JSON.stringify(e));
		S.entry.fields = S.entry.fields && !Array.isArray(S.entry.fields) ? S.entry.fields : {};
		S.tried = false;
		S.savedAt = 0;
		S.saveError = '';
		go(view || (e.state === 'draft' ? 'details' : 'confirm'));
	}

	/* ------------------------------------------------------------------ pieces of page */

	function whoLine() {
		var m = B.member;
		if (!m) { return ''; }
		var bits = [esc(m.name) + ' · <strong>' + esc(m.business) + '</strong>'];
		if (m.level) { bits.push(esc(m.level)); }
		if (m.expiry && !m.test) { bits.push('financial to ' + esc(m.expiry)); }
		return '<div class="ae-who"><span class="ae-av" aria-hidden="true">' + esc(m.initials || '') + '</span><span>' + bits.join(' · ') + '</span></div>';
	}
	function stepHead(n, title) {
		var c = cat();
		var e = S.entry;
		var steps = isExcellence()
			? ['Category', 'The nomination', 'Supporting files', 'Confirm']
			: ['Category', 'Project details', 'Photos', 'Confirm'];
		var views = ['pick', 'details', 'photos', 'confirm'];
		var prog = steps.map(function (s, i) {
			var cls = i + 1 === n ? ' on' : (i + 1 < n ? ' done' : '');
			var can = i > 0 && !!e;
			return '<li class="' + cls.trim() + '">' + (can && i + 1 !== n
				? '<button type="button" data-go="' + views[i] + '"><span>' + (i + 1) + '</span>' + esc(s) + '</button>'
				: '<span class="s"><span>' + (i + 1) + '</span>' + esc(s) + '</span>') + '</li>';
		}).join('');
		return '<div class="ae-steph">'
			+ '<button type="button" class="ae-round" data-act="home" aria-label="Your entries">' + icon('back') + '</button>'
			+ '<div class="t"><span class="eyebrow">Step ' + n + ' of 4' + (c ? ' · ' + esc(c.short) : '') + (e && e.code ? ' · ' + esc(e.code) : '') + '</span>'
			+ '<h1 class="disp">' + esc(title) + '</h1></div>'
			+ '</div><ol class="ae-prog">' + prog + '</ol>'
			+ (e ? '<span class="ae-saved ok" aria-live="polite">' + esc(savedText()) + '</span>' : '');
	}
	function guide() {
		var c = cat() || CATS[S.cat];
		if (!c) { return ''; }
		var rules = '';
		if (c.stream !== 'excellence') {
			rules = '<li>' + c.photos.min + ' to ' + c.photos.max + ' photos. No logos, watermarks or business names on them.</li>'
				+ (c.stream === 'member'
					? '<li>Australian and New Zealand projects only, not a school or learning environment.</li>'
					: '<li>Overseas and school or learning-environment projects are allowed, disclosed in the entry.</li>')
				+ '<li>Up to ' + B.perCategory + ' entries per business in this category. Enter each project once.</li>';
		} else {
			rules = '<li>A nomination statement, backed by ' + esc(c.evidence) + '.</li><li>Judged by ATFA. One winner, no runner-up.</li>';
		}
		c.extra.forEach(function (x) { rules += '<li>' + esc(x) + '</li>'; });
		return '<div class="ae-card ae-guide"><span class="eyebrow or">Category guidance</span>'
			+ '<strong class="g-t">' + esc(c.full) + '</strong>'
			+ '<p>' + esc(c.what) + '</p>'
			+ (c.not ? '<p class="not"><strong>Not this one.</strong> ' + esc(c.not) + '</p>' : '')
			+ '<ul>' + rules + '</ul>'
			+ '<a href="' + esc(B.terms) + '" target="_blank" rel="noopener">Awards entry terms and conditions</a></div>';
	}
	function aside() {
		var m = B.member;
		var who = m ? '<div class="ae-card"><span class="eyebrow">Entering as</span><strong class="g-t">' + esc(m.business) + '</strong>'
			+ '<p>' + esc(m.name) + (m.level ? ' · ' + esc(m.level) : '') + (m.number ? ' · membership ' + esc(m.number) : '') + (m.expiry && !m.test ? ' · financial to ' + esc(m.expiry) : '') + (m.joined ? ' · joined ' + esc(m.joined) : '') + '</p>'
			+ (S.entry ? '<p>Entries in this category: <strong>' + used(S.entry.cat) + ' of ' + B.perCategory + '</strong></p>' : '')
			+ (m.test ? '' : '<a href="' + esc(B.myMembership) + '">Change member details on My Membership</a>') + '</div>' : '';
		return '<aside class="ae-side">' + who + guide() + '</aside>';
	}
	function note() {
		var e = S.entry;
		var out = '';
		if (locked()) {
			out += '<div class="ae-note warn">' + esc(locked()) + '</div>';
		} else if (e && e.state !== 'draft' && STATES[e.state]) {
			var st = STATES[e.state];
			out += '<div class="ae-note"><span class="chip ' + st[1] + '">' + esc(st[0]) + '</span> '
				+ (e.state === 'submitted' ? 'This entry is in. Changes you make save straight away, until entries close on ' + esc(B.close) + '.' : '')
				+ (e.state === 'info' ? 'ATFA has asked for more information' + (e.note ? ': ' + esc(e.note) : '.') + ' Changes save straight away.' : '')
				+ (e.state === 'rejected' && e.note ? esc(e.note) : '')
				+ '</div>';
		}
		if (S.notice) { out += '<div class="ae-note warn" role="alert">' + esc(S.notice) + '</div>'; }
		return out;
	}
	function foot(primary, secondary) {
		return '<div class="ae-foot">' + primary + (secondary || '') + '</div>';
	}

	/* ------------------------------------------------------------------ fields */

	function fieldHTML(f) {
		var vals = S.entry.fields;
		var v = vals[f.key];
		var id = 'ae-f-' + f.key;
		var dis = editable(S.entry) ? '' : ' disabled';
		var req = isReq(f, vals);
		var miss = S.tried && req && (f.type === 'check' ? !v : !String(v == null ? '' : v).trim());
		var opt = f.req === false && !/optional/i.test(f.label) ? ' <span class="opt">optional</span>' : '';
		var help = f.help ? '<span class="help" id="' + id + '-h">' + esc(f.help) + '</span>' : '';
		var aria = (f.help ? ' aria-describedby="' + id + '-h"' : '') + (req ? ' aria-required="true"' : '');
		var cls = 'ae-f ae-f-' + f.type + (f.half ? ' half' : '') + (miss ? ' miss' : '') + (shown(f, vals) ? '' : ' hide');
		var html = '';
		switch (f.type) {
			case 'textarea':
				var n = String(v || '').length;
				html = '<label for="' + id + '">' + esc(f.label) + opt + '</label>' + help
					+ '<textarea id="' + id + '" data-k="' + f.key + '" rows="' + (f.rows || 4) + '" maxlength="' + f.max + '"' + (f.ph ? ' placeholder="' + esc(f.ph) + '"' : '') + aria + dis + '>' + esc(v || '') + '</textarea>'
					+ '<span class="cnt" data-cnt="' + f.key + '">' + n + ' of ' + f.max + ' characters</span>';
				break;
			case 'select':
				var o = '<option value="">Choose…</option>';
				Object.keys(f.options).forEach(function (k) { o += '<option value="' + esc(k) + '"' + (v === k ? ' selected' : '') + '>' + esc(f.options[k]) + '</option>'; });
				html = '<label for="' + id + '">' + esc(f.label) + opt + '</label><select id="' + id + '" data-k="' + f.key + '"' + aria + dis + '>' + o + '</select>' + help;
				break;
			case 'month':
				var parts = String(v || '').split('-');
				var y = parts[0] || '', m = parts[1] || '';
				var mo = '<option value="">Month</option>';
				MONTHS.forEach(function (name, i) { var mm = (i < 9 ? '0' : '') + (i + 1); mo += '<option value="' + mm + '"' + (m === mm ? ' selected' : '') + '>' + name + '</option>'; });
				var yo = '<option value="">Year</option>';
				for (var yr = B.yearTo; yr >= B.yearFrom; yr--) { yo += '<option value="' + yr + '"' + (String(yr) === y ? ' selected' : '') + '>' + yr + '</option>'; }
				html = '<label for="' + id + '">' + esc(f.label) + opt + '</label><div class="ae-pair"><select id="' + id + '" data-month="' + f.key + '" data-part="m" aria-label="Month completed"' + dis + '>' + mo + '</select>'
					+ '<select data-month="' + f.key + '" data-part="y" aria-label="Year completed"' + dis + '>' + yo + '</select></div>' + help;
				break;
			case 'yesno':
				html = '<span class="lab" id="' + id + '">' + esc(f.label) + '</span>' + help
					+ '<div class="ae-yn" role="radiogroup" aria-labelledby="' + id + '">'
					+ ['yes', 'no'].map(function (k) {
						return '<button type="button" role="radio" aria-checked="' + (v === k ? 'true' : 'false') + '" data-yn="' + f.key + '" data-v="' + k + '" class="' + (v === k ? 'on' : '') + '"' + dis + '>' + (k === 'yes' ? 'Yes' : 'No') + '</button>';
					}).join('') + '</div>';
				break;
			case 'check':
				var label = esc(f.label);
				if (f.terms) {
					label = label.replace('Awards Entry Terms and Conditions', '<a href="' + esc(B.terms) + '" target="_blank" rel="noopener">Awards Entry Terms and Conditions</a>');
				}
				html = '<label class="ae-check"><input type="checkbox" data-k="' + f.key + '"' + (v ? ' checked' : '') + dis + '><span class="box" aria-hidden="true">' + icon('check') + '</span><span class="txt">' + label + '</span></label>';
				break;
			default:
				html = '<label for="' + id + '">' + esc(f.label) + opt + '</label>' + help
					+ '<input id="' + id + '" type="text" data-k="' + f.key + '"' + (f.type === 'number' ? ' inputmode="decimal"' : '') + ' maxlength="' + f.max + '" value="' + esc(v || '') + '"' + (f.ph ? ' placeholder="' + esc(f.ph) + '"' : '') + ' autocomplete="off"' + aria + dis + '>';
		}
		return '<div class="' + cls + '" data-field="' + f.key + '">' + html + '</div>';
	}
	function refreshShown() {
		if (!S.entry) { return; }
		fieldsFor(S.entry.cat).forEach(function (f) {
			var el = $('[data-field="' + f.key + '"]');
			if (el) { el.classList.toggle('hide', !shown(f, S.entry.fields)); }
		});
	}

	/* ------------------------------------------------------------------ views */

	function viewHome() {
		var list = S.entries;
		var items = list.map(function (e) {
			var c = CATS[e.cat] || { short: e.cat, stream: '' };
			var st = STATES[e.state] || ['', ''];
			var count = c.stream === 'excellence' ? e.files.length + ' file' + (e.files.length === 1 ? '' : 's') : e.photos.length + ' photo' + (e.photos.length === 1 ? '' : 's');
			var thumb = e.photos[0] ? '<img src="' + esc(e.photos[0].thumb) + '" alt="" loading="lazy">' : '<span class="ph0">' + icon(c.stream === 'excellence' ? 'file' : 'camera') + '</span>';
			var acts = '';
			if (S.confirm === 'del-' + e.id) {
				acts = '<span class="ae-ask">Delete this draft?</span><button type="button" class="btn btn-danger sm" data-act="del-yes" data-id="' + e.id + '">Delete</button><button type="button" class="btn btn-ghost sm" data-act="ask-no">Keep it</button>';
			} else if (e.state === 'draft') {
				acts = (locked() ? '' : '<button type="button" class="btn btn-primary sm" data-open="' + e.id + '">Continue</button><button type="button" class="btn btn-link sm" data-act="del" data-id="' + e.id + '">Delete draft</button>');
			} else {
				acts = '<button type="button" class="btn btn-ghost sm" data-open="' + e.id + '">' + (editable(e) ? 'View or change' : 'View') + '</button>';
			}
			return '<li class="ae-item">'
				+ '<div class="th">' + thumb + '</div>'
				+ '<div class="m"><div class="top"><span class="chip ' + st[1] + '">' + esc(st[0]) + '</span>' + (e.code ? '<strong class="code">' + esc(e.code) + '</strong>' : '') + '</div>'
				+ '<div class="nm">' + (e.name ? esc(e.name) : '<em>No name yet</em>') + '</div>'
				+ '<div class="meta">' + esc(c.short) + ' · ' + count + ' · ' + (e.state === 'draft' ? 'saved ' : (e.submitted ? 'submitted ' : 'updated ')) + esc(when(e.state === 'draft' || !e.submitted ? e.updated : e.submitted)) + (!e.mine && e.by ? ' · by ' + esc(e.by) : '') + '</div>'
				+ (e.note ? '<div class="nt">' + esc(e.note) + '</div>' : '')
				+ '</div><div class="a">' + acts + '</div></li>';
		}).join('');
		var none = !list.length;
		return '<div class="ae-home">'
			+ '<div class="ae-h"><span class="eyebrow">ATFA Flooring Awards 2027</span><h1 class="disp">' + (none ? 'Enter the awards' : 'Your entries') + '</h1>'
			+ (none ? '<p class="lead">Takes about ten minutes. Photos go straight from your camera roll, and your answers save as you go, so you can finish later on any device.</p>' : '')
			+ '</div>'
			+ whoLine() + note()
			+ (none ? '' : '<ul class="ae-list">' + items + '</ul>')
			+ (locked() ? '' : '<button type="button" class="btn btn-primary wide" data-act="new">' + icon('plus') + (none ? 'Start your entry' : 'Start a new entry') + '</button>')
			+ '<p class="fine">Up to ' + B.perCategory + ' entries per business in each category, shared by everyone at ' + esc(B.member ? B.member.business : 'your business') + '. Each project once only. Entries close ' + esc(B.close) + '.</p>'
			+ '</div>';
	}

	function viewPick() {
		var stream = S.stream || (S.cat && CATS[S.cat] ? CATS[S.cat].stream : 'member');
		S.stream = stream;
		var seg = STREAMS.map(function (s) {
			var n = B.cats.filter(function (c) { return c.stream === s.key; }).length;
			return '<button type="button" class="seg' + (s.key === stream ? ' on' : '') + '" data-stream="' + s.key + '" aria-pressed="' + (s.key === stream) + '"><span>' + esc(s.label) + '</span><small>' + n + ' ' + esc(s.sub) + '</small></button>';
		}).join('');
		var hint = STREAMS.filter(function (s) { return s.key === stream; })[0].hint;
		var rows = B.cats.filter(function (c) { return c.stream === stream; }).map(function (c) {
			var u = used(c.key), full = u >= B.perCategory && !(B.member && B.member.test);
			var mine = S.changing && S.entry && S.entry.cat === c.key;
			return '<button type="button" class="ae-row' + (S.cat === c.key ? ' on' : '') + (full ? ' full' : '') + '" data-cat="' + c.key + '"' + (full ? ' disabled' : '') + ' aria-pressed="' + (S.cat === c.key) + '">'
				+ '<span class="t">' + esc(c.name) + (c.new ? ' <span class="tag-new">New</span>' : '') + '</span>'
				+ '<span class="mm">' + (mine ? 'current' : (full ? 'Full: ' : '') + u + ' of ' + B.perCategory + ' used') + '</span></button>';
		}).join('');
		var chosen = S.cat && CATS[S.cat] ? CATS[S.cat] : null;
		var detail = chosen ? '<details class="ae-more"><summary>What goes in ' + esc(chosen.short) + '?</summary><p>' + esc(chosen.what) + '</p>' + (chosen.not ? '<p class="not"><strong>Not this one.</strong> ' + esc(chosen.not) + '</p>' : '') + '</details>' : '';
		var cta = S.changing ? 'Change to ' : 'Continue with ';
		return '<div class="ae-steph">'
			+ '<button type="button" class="ae-round" data-act="' + (S.changing ? 'back-details' : 'home') + '" aria-label="Back">' + icon('back') + '</button>'
			+ '<div class="t"><span class="eyebrow">Step 1 of 4</span><h1 class="disp">What are you entering?</h1></div></div>'
			+ whoLine()
			+ '<div class="ae-pickwrap"><div class="ae-seg" role="group" aria-label="Kind of award">' + seg + '</div>'
			+ '<p class="hint">' + esc(hint) + '</p>'
			+ '<div class="ae-rows">' + rows + '</div>' + detail + '</div>'
			+ foot('<button type="button" class="btn btn-primary wide" data-act="pick-go"' + (chosen ? '' : ' disabled') + '>' + (chosen ? cta + esc(chosen.short) : 'Choose a category') + icon('next') + '</button>',
				'<span class="fine c">Up to ' + B.perCategory + ' projects per category for your business. Each project once only.</span>');
	}

	function viewDetails() {
		var c = cat();
		var e = S.entry;
		var fs = fieldsFor(e.cat).filter(function (f) { return f.step === 2; });
		var change = e.state === 'draft' && editable(e) ? '<button type="button" class="btn btn-link sm" data-act="change-cat">Change category</button>' : '';
		var catLine = '<div class="ae-catline"><span class="eyebrow or">' + esc(B.streamLabels[c.stream]) + '</span><strong>' + esc(c.full) + '</strong>' + change + '</div>';
		var body = fs.map(fieldHTML).join('');
		return stepHead(2, c.stream === 'excellence' ? 'The nomination' : 'About the project')
			+ '<div class="ae-cols"><div class="ae-main">' + note() + catLine
			+ (c.stream === 'member' ? '<p class="lead s">Shown to members during voting, without your business name.</p>' : '')
			+ (c.stream === 'panel' ? '<p class="lead s">Seen by the expert panel without your business name.</p>' : '')
			+ '<div class="ae-form">' + body + '</div>'
			+ foot('<button type="button" class="btn btn-primary wide" data-go="photos">' + (c.stream === 'excellence' ? 'Next: supporting files' : 'Next: add photos') + icon('next') + '</button>',
				'<button type="button" class="btn btn-ghost wide" data-act="home">' + (e.state === 'draft' ? 'Save and finish later' : 'Back to your entries') + '</button>')
			+ '</div>' + aside() + '</div>';
	}

	function viewPhotos() {
		var c = cat();
		var e = S.entry;
		var exc = c.stream === 'excellence';
		var lim = exc ? c.files : c.photos;
		var have = exc ? e.files.length : e.photos.length;
		var waiting = S.queue.filter(function (q) { return q.state !== 'done'; }).length;
		var can = editable(e) && have + waiting < lim.max;
		var desktop = window.matchMedia && window.matchMedia('(hover:hover) and (pointer:fine)').matches;
		var tiles = '';
		if (exc) {
			tiles = '<ul class="ae-files">' + e.files.map(function (f) {
				return '<li><span class="ic">' + icon('file') + '</span><a href="' + esc(f.url) + '" target="_blank" rel="noopener">' + esc(f.name) + '</a><span class="kb">' + (f.kb > 1024 ? (f.kb / 1024).toFixed(1) + ' MB' : f.kb + ' KB') + '</span>'
					+ (editable(e) ? '<button type="button" class="ae-round sm" data-act="file-del" data-fid="' + esc(f.id) + '" aria-label="Remove ' + esc(f.name) + '">' + icon('x') + '</button>' : '') + '</li>';
			}).join('') + S.queue.filter(function (q) { return q.state !== 'done'; }).map(queueRow).join('') + '</ul>';
		} else {
			tiles = '<div class="ae-grid">' + e.photos.map(function (p, i) {
				var size = (i + 1) + '<span class="kb"> · ' + (p.kb > 1024 ? (p.kb / 1024).toFixed(1) + ' MB' : p.kb + ' KB') + '</span>';
				var row = editable(e)
					? '<div class="pr"><button type="button" class="mv" data-act="ph-move" data-pid="' + esc(p.id) + '" data-d="-1" aria-label="Move photo ' + (i + 1) + ' earlier"' + (i === 0 ? ' disabled' : '') + '>' + icon('left') + '</button>'
						+ '<button type="button" class="mv" data-act="ph-move" data-pid="' + esc(p.id) + '" data-d="1" aria-label="Move photo ' + (i + 1) + ' later"' + (i === e.photos.length - 1 ? ' disabled' : '') + '>' + icon('right') + '</button>'
						+ '<span class="sz">' + size + '</span>'
						+ (i > 0 ? '<button type="button" class="mk" data-act="ph-cover" data-pid="' + esc(p.id) + '">Make cover</button>' : '') + '</div>'
					: '<figcaption>' + size + '</figcaption>';
				return '<figure class="ae-ph"><a href="' + esc(p.large) + '" target="_blank" rel="noopener" class="im"><img src="' + esc(p.thumb) + '" alt="Photo ' + (i + 1) + (i === 0 ? ', the cover' : '') + '" loading="lazy"></a>'
					+ (i === 0 ? '<span class="cvb">Cover</span>' : '')
					+ (editable(e) ? '<button type="button" class="px" data-act="ph-del" data-pid="' + esc(p.id) + '" aria-label="Remove photo ' + (i + 1) + '">' + icon('x') + '</button>' : '')
					+ row + '</figure>';
			}).join('') + S.queue.filter(function (q) { return q.state !== 'done'; }).map(queueTile).join('') + '</div>';
		}
		var pickLabel = exc
			? (desktop ? 'Drag files here, or click to choose' : 'Choose files')
			: (desktop ? 'Drag photos here, or click to choose' : 'Choose from camera roll');
		var accept = exc ? '.pdf,.doc,.docx,.ppt,.pptx,.jpg,.jpeg,.png,.webp,image/*' : 'image/*';
		var picker = can ? '<label class="ae-drop" data-drop>' + icon(exc ? 'file' : 'camera') + '<span class="t">' + pickLabel + '</span>'
			+ '<span class="s">' + (exc ? 'PDF, Word or PowerPoint, or photos. Up to ' + lim.mb + ' MB each.' : 'JPG, PNG or HEIC. Shrunk ' + (desktop ? 'in your browser' : 'on your phone') + ' before upload, so big camera files are fine.') + '</span>'
			+ '<input type="file" id="ae-file" accept="' + accept + '" multiple></label>'
			: (editable(e) ? '<div class="ae-note">That\'s the most ' + (exc ? 'files' : 'photos') + ' this category takes. Remove one to add another.</div>' : '');
		var counter = '<div class="ae-count"><strong>' + have + '</strong> of ' + lim.max + ' added · ' + lim.min + ' minimum' + (waiting ? ' · <span class="up">' + waiting + ' uploading</span>' : '') + '</div>';
		var tips = exc
			? '<p class="fine">Back up the statement with ' + esc(c.evidence) + '. Everything you add must be accurate, and you need permission to share it.</p>'
			: '<p class="fine">No logos, watermarks or business names on the photos. The first photo is the cover ' + (c.stream === 'member' ? 'members see when voting' : 'the panel sees first') + '.' + (c.extra.length ? ' ' + esc(c.extra.join(' ')) : '') + '</p>'
				+ '<p class="fine">Photos are shrunk ' + (desktop ? 'in your browser' : 'on your phone') + ' before upload (max 3000 px, about 1 MB each), so ten photos upload in under a minute on mobile data.</p>';
		return stepHead(3, exc ? 'Supporting files' : 'Add ' + lim.min + ' to ' + lim.max + ' photos')
			+ '<div class="ae-cols"><div class="ae-main">' + note() + picker + counter + tiles + tips
			+ foot('<button type="button" class="btn btn-primary wide" data-go="confirm">Next: confirm and submit' + icon('next') + '</button>',
				'<button type="button" class="btn btn-ghost wide" data-act="home">' + (e.state === 'draft' ? 'Save and finish later' : 'Back to your entries') + '</button>')
			+ '</div>' + aside() + '</div>';
	}
	function queueTile(q) {
		return '<figure class="ae-ph up' + (q.state === 'error' ? ' err' : '') + '">' + (q.preview ? '<span class="im"><img src="' + q.preview + '" alt=""></span>' : '<span class="im"></span>')
			+ '<div class="bar"><i style="width:' + Math.round((q.pct || 0) * 100) + '%"></i></div>'
			+ '<figcaption>' + esc(q.msg || '') + '</figcaption>'
			+ (q.state === 'error' ? '<div class="pr"><button type="button" class="btn btn-link sm" data-act="q-retry" data-uid="' + q.uid + '">Retry</button><button type="button" class="btn btn-link sm" data-act="q-drop" data-uid="' + q.uid + '">Remove</button></div>' : '') + '</figure>';
	}
	function queueRow(q) {
		return '<li class="' + (q.state === 'error' ? 'err' : 'up') + '"><span class="ic">' + icon('file') + '</span><span class="nm">' + esc(q.file.name) + '</span>'
			+ '<span class="kb">' + esc(q.msg || '') + '</span>'
			+ (q.state === 'error' ? '<button type="button" class="btn btn-link sm" data-act="q-retry" data-uid="' + q.uid + '">Retry</button><button type="button" class="btn btn-link sm" data-act="q-drop" data-uid="' + q.uid + '">Remove</button>' : '<span class="bar"><i style="width:' + Math.round((q.pct || 0) * 100) + '%"></i></span>')
			+ '</li>';
	}

	function viewConfirm() {
		var c = cat();
		var e = S.entry;
		var fs = fieldsFor(e.cat).filter(function (f) { return f.step === 4; });
		var m = B.member || {};
		var html = '';
		var contributors = fs.filter(function (f) { return f.key === 'contributors' || f.key === 'contributors_none'; });
		var news = fs.filter(function (f) { return f.newcomers; });
		var decl = fs.filter(function (f) { return f.key.indexOf('d_') === 0; });
		if (contributors.length) {
			html += '<div class="ae-form">' + contributors.map(fieldHTML).join('') + '</div>';
		}
		if (news.length && m.newcomer !== false) {
			html += '<div class="ae-news"><div class="h"><span class="eyebrow or">Newcomers Award</span><span class="tag-new">You may be eligible</span></div>'
				+ '<p>' + (m.joined ? 'Our records show ' + esc(m.business) + ' joined ATFA in ' + esc(m.joined) + '.' : 'For members in their first five years who have never won or placed.') + ' ATFA checks membership and award history before the dinner.</p>'
				+ fieldHTML(news[0]) + '</div>';
		}
		html += '<div class="ae-decl"><span class="eyebrow">Declarations</span>' + decl.map(fieldHTML).join('') + '</div>';
		var probs = (e.problems || []);
		var plist = '';
		if (e.state === 'draft' && probs.length && (S.tried || probs.some(function (p) { return p.key === 'photos' || p.key === 'files'; }))) {
			var steps = {};
			fieldsFor(e.cat).forEach(function (f) { steps[f.key] = f.step; });
			plist = '<div class="ae-probs" role="alert"><strong>Before you can submit</strong><ul>' + probs.map(function (p) {
				var st = p.key === 'photos' || p.key === 'files' ? 3 : (steps[p.key] || 4);
				var to = st === 2 ? 'details' : (st === 3 ? 'photos' : '');
				return '<li>' + esc(p.msg) + (to ? ' <button type="button" class="btn btn-link sm" data-go="' + to + '">Fix</button>' : '') + '</li>';
			}).join('') + '</ul></div>';
		}
		var primary;
		if (e.state === 'draft') {
			primary = editable(e) ? '<button type="button" class="btn btn-primary wide" data-act="submit">' + icon('check') + 'Submit ' + (c.stream === 'excellence' ? 'nomination' : 'entry') + '</button>' : '';
		} else {
			primary = '<button type="button" class="btn btn-primary wide" data-act="home">' + icon('check') + 'Done</button>';
		}
		var withdraw = '';
		if ((e.state === 'submitted' || e.state === 'info') && editable(e)) {
			withdraw = S.confirm === 'wd'
				? '<div class="ae-ask-row"><span>Withdraw ' + esc(e.code) + '? ATFA keeps a record, but it won\'t be judged.</span><button type="button" class="btn btn-danger sm" data-act="wd-yes">Withdraw</button><button type="button" class="btn btn-ghost sm" data-act="ask-no">Keep it</button></div>'
				: '<button type="button" class="btn btn-link" data-act="wd">Withdraw this entry</button>';
		}
		return stepHead(4, 'Confirm and submit')
			+ '<div class="ae-cols"><div class="ae-main">' + note() + summary() + html + plist
			+ foot(primary, '<span class="fine c">' + (e.state === 'draft' ? 'You can change this entry until entries close on ' + esc(B.close) + '.' : 'Submitted ' + esc(when(e.submitted)) + '. Changes save as you go, until ' + esc(B.close) + '.') + '</span>' + withdraw)
			+ '</div>' + aside() + '</div>';
	}
	function summary() {
		var c = cat(), e = S.entry, f = e.fields;
		var bits = [esc(c.full)];
		if (c.stream !== 'excellence') {
			if (f.suburb || f.region) { bits.push(esc([f.suburb, f.region].filter(Boolean).join(' '))); }
			bits.push(e.photos.length + ' photo' + (e.photos.length === 1 ? '' : 's'));
		} else {
			bits.push(e.files.length + ' supporting file' + (e.files.length === 1 ? '' : 's'));
		}
		var cover = e.photos[0] ? '<img src="' + esc(e.photos[0].thumb) + '" alt="">' : '';
		return '<div class="ae-sum">' + cover + '<div><strong>' + esc(e.name || (c.stream === 'excellence' ? 'Nomination' : 'Your project')) + '</strong><span>' + bits.join(' · ') + '</span></div></div>';
	}

	function viewDone() {
		var c = cat(), e = S.entry, f = e.fields;
		var left = Math.max(0, B.perCategory - used(e.cat));
		var bits = [esc(c.full)];
		if (c.stream !== 'excellence') {
			if (f.suburb) { bits.push(esc(f.suburb + (f.region ? ' ' + f.region : ''))); }
			bits.push(e.photos.length + ' photos');
			if (f.newcomers) { bits.push('Newcomers Award opted in'); }
		} else {
			bits.push(e.files.length + ' supporting file' + (e.files.length === 1 ? '' : 's'));
		}
		var next = c.stream === 'excellence'
			? ['ATFA checks every nomination after entries close on ' + B.close + '. We\'ll email you if anything needs clarifying.', 'Excellence awards are judged by ATFA. One winner per category, announced at the dinner on Saturday 22 May, Sydney Olympic Park.']
			: ['ATFA checks eligibility after entries close on ' + B.close + '. We\'ll email you if anything needs clarifying.',
				c.stream === 'member' ? 'Member voting runs 12 April to 2 May. Your entry appears without your business name.' : 'The expert panel judges this category from 12 April to 2 May. No member voting.',
				'Finalists are announced on 5 May. Winners at the dinner, Saturday 22 May, Sydney Olympic Park.'];
		if (c.stream === 'member') { next.push('No vote-canvassing on social media: ATFA may remove entries that are promoted for votes.'); }
		return '<div class="ae-done">'
			+ '<span class="eyebrow ok">' + icon('check') + (e.test ? 'Test entry received' : 'Entry received') + '</span>'
			+ '<h1 class="disp">You\'re in.</h1>'
			+ '<div class="ae-code"><span>Entry</span><strong>' + esc(e.code) + '</strong></div>'
			+ '<p class="mail">A copy has been emailed to ' + esc(B.member ? B.member.email : '') + (e.test ? ' (staff test: nobody else was emailed)' : '') + '.</p>'
			+ '<div class="ae-card"><strong class="g-t">' + esc(e.name) + '</strong><p>' + bits.join(' · ') + '</p></div>'
			+ '<h2 class="disp">What happens next</h2><ul class="ae-next">' + next.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>'
			+ '<div class="ae-done-acts">'
			+ (left > 0 && !locked() ? '<button type="button" class="btn btn-primary wide" data-act="again" data-cat="' + e.cat + '">' + icon('plus') + 'Enter another ' + (c.stream === 'excellence' ? 'nomination' : 'project') + ' · ' + left + ' left in this category</button>' : '')
			+ '<button type="button" class="btn btn-ghost wide" data-act="home">Your entries</button>'
			+ '<a class="btn btn-ghost wide" href="' + esc(B.awards) + '">Back to the awards page</a></div></div>';
	}

	function render() {
		var html;
		if (S.view === 'pick') { html = viewPick(); }
		else if (S.view === 'details' && S.entry) { html = viewDetails(); }
		else if (S.view === 'photos' && S.entry) { html = viewPhotos(); }
		else if (S.view === 'confirm' && S.entry) { html = viewConfirm(); }
		else if (S.view === 'done' && S.entry) { html = viewDone(); }
		else { S.view = 'home'; html = viewHome(); }
		root.innerHTML = html;
		root.setAttribute('data-view', S.view);
	}

	/* ------------------------------------------------------------------ uploads */

	var uid = 0;
	function addFiles(list) {
		var c = cat(), e = S.entry;
		if (!c || !e || !editable(e)) { return; }
		var exc = c.stream === 'excellence';
		var lim = exc ? c.files : c.photos;
		var have = (exc ? e.files.length : e.photos.length) + S.queue.filter(function (q) { return q.state !== 'done'; }).length;
		var room = Math.max(0, lim.max - have);
		var files = [].slice.call(list);
		if (files.length > room) {
			S.notice = 'Only ' + room + ' more ' + (exc ? 'file' : 'photo') + (room === 1 ? '' : 's') + ' fit in this category, so ' + (files.length - room) + ' weren\'t added.';
			files = files.slice(0, room);
		} else {
			S.notice = '';
		}
		files.forEach(function (f) {
			S.queue.push({ uid: ++uid, file: f, state: 'queued', pct: 0, msg: 'Waiting…', preview: '', exc: exc, entry: e.id });
		});
		render();
		pump();
	}
	function pump() {
		if (S.uploading) { return; }
		var q = S.queue.filter(function (x) { return x.state === 'queued'; })[0];
		if (!q) { return; }
		S.uploading = true;
		var isImage = /^image\//.test(q.file.type) || /\.(jpe?g|png|heic|heif|webp)$/i.test(q.file.name);
		var limitMb = B.filesMb;
		var step = Promise.resolve(null);
		if (isImage) {
			q.state = 'shrinking'; q.msg = 'Shrinking…'; tick();
			step = shrink(q.file);
		}
		step.then(function (small) {
			var blob = q.file, name = q.file.name;
			if (small) {
				blob = small.blob;
				name = name.replace(/\.[a-z0-9]+$/i, '') + '.jpg';
				if (!q.preview) { q.preview = URL.createObjectURL(blob); }
			} else if (isImage && !q.exc) {
				// The browser couldn't read it (often HEIC on a computer). Send it as it is if the site can read it.
				if (!/\.(jpe?g|png|webp)$/i.test(q.file.name) || q.file.size > 25 * 1048576) {
					return { ok: false, message: 'We couldn\'t read ' + q.file.name + '. Save it as a JPG, or add it from your phone.' };
				}
			}
			if (q.exc && blob.size > limitMb * 1048576) {
				return { ok: false, message: q.file.name + ' is over ' + limitMb + ' MB. Please make it smaller.' };
			}
			q.state = 'uploading'; q.msg = 'Uploading…'; tick();
			return upload('entries/' + q.entry + (q.exc ? '/files' : '/photos'), q.exc ? 'file' : 'photo', blob, name, function (p) {
				q.pct = p; q.msg = 'Uploading ' + Math.round(p * 100) + '%'; tickBar(q);
			});
		}).then(function (r) {
			S.uploading = false;
			if (r && r.ok) {
				q.state = 'done';
				if (q.preview) { URL.revokeObjectURL(q.preview); }
				if (S.entry && S.entry.id === r.entry.id) {
					S.entry.photos = r.entry.photos;
					S.entry.files = r.entry.files;
					S.entry.problems = r.entry.problems;
					S.entry.updated = r.entry.updated;
					upsert(JSON.parse(JSON.stringify(S.entry)));
				} else {
					upsert(r.entry);
				}
				S.savedAt = Math.floor(Date.now() / 1000);
			} else {
				q.state = 'error';
				q.msg = (r && r.message) || 'Upload failed.';
			}
			S.queue = S.queue.filter(function (x) { return x.state !== 'done'; });
			if (S.view === 'photos') { render(); }
			pump();
		});
	}
	function tick() { if (S.view === 'photos') { render(); } }
	function tickBar(q) {
		var tiles = $$('.ae-ph.up i, .ae-files li.up .bar i');
		var waiting = S.queue.filter(function (x) { return x.state !== 'done'; });
		var i = waiting.indexOf(q);
		if (tiles[i]) { tiles[i].style.width = Math.round(q.pct * 100) + '%'; }
		var caps = $$('.ae-ph.up figcaption, .ae-files li.up .kb');
		if (caps[i]) { caps[i].textContent = q.msg; }
	}

	/* ------------------------------------------------------------------ actions */

	function startEntry(catKey) {
		S.notice = '';
		var btn = $('[data-act="pick-go"]');
		if (btn) { btn.disabled = true; btn.textContent = 'Starting…'; }
		api('entries', { method: 'POST', body: { cat: catKey } }).then(function (r) {
			if (!r.ok) { S.notice = r.message; render(); return; }
			S.entries.unshift(r.entry);
			S.entry = r.entry;
			S.entry.fields = {};
			S.tried = false;
			go('details');
		});
	}
	function changeCat(catKey) {
		api('entries/' + S.entry.id, { method: 'POST', body: { cat: catKey, fields: {} } }).then(function (r) {
			if (!r.ok) { S.notice = r.message; render(); return; }
			var mine = S.entry.fields;
			S.entry = r.entry;
			S.entry.fields = r.entry.fields && !Array.isArray(r.entry.fields) ? r.entry.fields : {};
			Object.keys(S.dirty).forEach(function (k) { S.entry.fields[k] = mine[k]; });
			upsert(S.entry);
			S.changing = false;
			go('details');
		});
	}
	function submit() {
		var btn = $('[data-act="submit"]');
		if (btn) { btn.disabled = true; btn.innerHTML = 'Submitting…'; }
		flush().then(function (ok) {
			if (ok === false) { S.notice = S.saveError; render(); return null; }
			return api('entries/' + S.entry.id + '/submit', { method: 'POST' });
		}).then(function (r) {
			if (!r) { return; }
			if (!r.ok) {
				S.tried = true;
				if (r.problems) { S.entry.problems = r.problems; S.notice = ''; } else { S.notice = r.message; }
				render();
				var p = $('.ae-probs') || $('.ae-note.warn');
				if (p) { p.scrollIntoView({ block: 'center' }); }
				return;
			}
			S.entry = r.entry;
			upsert(r.entry);
			if (r.counts) { S.counts = r.counts; }
			go('done', { replace: true });
		});
	}

	root.addEventListener('click', function (ev) {
		var t = ev.target.closest('button, a');
		if (!t || !root.contains(t)) { return; }
		var act = t.getAttribute('data-act');
		if (t.hasAttribute('data-go')) { ev.preventDefault(); go(t.getAttribute('data-go')); return; }
		if (t.hasAttribute('data-open')) {
			var e = S.entries.filter(function (o) { return o.id === +t.getAttribute('data-open'); })[0];
			if (e) { openEntry(e); }
			return;
		}
		if (t.hasAttribute('data-stream')) { S.stream = t.getAttribute('data-stream'); S.cat = null; render(); return; }
		if (t.hasAttribute('data-cat') && !act) { S.cat = t.getAttribute('data-cat'); render(); var go2 = $('[data-act="pick-go"]'); if (go2 && window.matchMedia('(max-width:700px)').matches) { go2.focus({ preventScroll: true }); } return; }
		if (t.hasAttribute('data-yn')) {
			setField(t.getAttribute('data-yn'), t.getAttribute('data-v'));
			$$('[data-yn="' + t.getAttribute('data-yn') + '"]').forEach(function (b) { var on = b === t; b.classList.toggle('on', on); b.setAttribute('aria-checked', on ? 'true' : 'false'); });
			return;
		}
		switch (act) {
			case 'home':
				flush().then(function () {
					S.entry = null; S.changing = false; S.cat = null; S.stream = null; S.dirty = {}; S.saveError = '';
					go('home');
				});
				break;
			case 'new':
				S.entry = null; S.changing = false; S.cat = null; S.stream = null;
				go('pick');
				break;
			case 'again':
				var ck = t.getAttribute('data-cat');
				S.entry = null; S.changing = false; S.cat = ck; S.stream = CATS[ck].stream;
				go('pick');
				break;
			case 'pick-go':
				if (!S.cat) { return; }
				if (S.changing && S.entry) { changeCat(S.cat); } else { startEntry(S.cat); }
				break;
			case 'change-cat':
				S.changing = true; S.cat = S.entry.cat; S.stream = CATS[S.entry.cat].stream;
				go('pick');
				break;
			case 'back-details':
				S.changing = false;
				go('details');
				break;
			case 'submit':
				submit();
				break;
			case 'del':
				S.confirm = 'del-' + t.getAttribute('data-id'); render();
				break;
			case 'ask-no':
				S.confirm = ''; render();
				break;
			case 'del-yes':
				var did = +t.getAttribute('data-id');
				api('entries/' + did, { method: 'DELETE' }).then(function (r) {
					if (!r.ok) { S.notice = r.message; } else { S.entries = S.entries.filter(function (o) { return o.id !== did; }); }
					S.confirm = ''; render();
				});
				break;
			case 'wd':
				S.confirm = 'wd'; render();
				break;
			case 'wd-yes':
				api('entries/' + S.entry.id + '/withdraw', { method: 'POST' }).then(function (r) {
					if (!r.ok) { S.notice = r.message; render(); return; }
					upsert(r.entry);
					if (r.counts) { S.counts = r.counts; }
					S.entry = null;
					go('home');
				});
				break;
			case 'ph-del':
				var pid = t.getAttribute('data-pid');
				t.disabled = true;
				api('entries/' + S.entry.id + '/photos/' + encodeURIComponent(pid), { method: 'DELETE' }).then(function (r) {
					if (!r.ok) { S.notice = r.message; } else { S.entry.photos = r.entry.photos; S.entry.problems = r.entry.problems; upsert(JSON.parse(JSON.stringify(S.entry))); S.notice = ''; }
					render();
				});
				break;
			case 'ph-move':
			case 'ph-cover':
				var ids = S.entry.photos.map(function (p) { return p.id; });
				var from = ids.indexOf(t.getAttribute('data-pid'));
				var moving = ids.splice(from, 1)[0];
				ids.splice(act === 'ph-cover' ? 0 : Math.max(0, from + (+t.getAttribute('data-d'))), 0, moving);
				var byId = {};
				S.entry.photos.forEach(function (p) { byId[p.id] = p; });
				S.entry.photos = ids.map(function (k) { return byId[k]; });
				render();
				api('entries/' + S.entry.id + '/photos/order', { method: 'POST', body: { order: ids } }).then(function (r) {
					if (r.ok) { S.entry.photos = r.entry.photos; upsert(JSON.parse(JSON.stringify(S.entry))); } else { S.notice = r.message; render(); }
				});
				break;
			case 'file-del':
				var fid = t.getAttribute('data-fid');
				t.disabled = true;
				api('entries/' + S.entry.id + '/files/' + encodeURIComponent(fid), { method: 'DELETE' }).then(function (r) {
					if (!r.ok) { S.notice = r.message; } else { S.entry.files = r.entry.files; S.entry.problems = r.entry.problems; upsert(JSON.parse(JSON.stringify(S.entry))); S.notice = ''; }
					render();
				});
				break;
			case 'q-retry':
				S.queue.forEach(function (q) { if (q.uid === +t.getAttribute('data-uid')) { q.state = 'queued'; q.msg = 'Waiting…'; q.pct = 0; } });
				render(); pump();
				break;
			case 'q-drop':
				S.queue = S.queue.filter(function (q) { return q.uid !== +t.getAttribute('data-uid'); });
				render();
				break;
		}
	});

	root.addEventListener('input', function (ev) {
		var t = ev.target;
		var k = t.getAttribute('data-k');
		if (!k || t.type === 'checkbox') { return; }
		setField(k, t.value);
		var cnt = $('[data-cnt="' + k + '"]');
		if (cnt) { cnt.textContent = t.value.length + ' of ' + t.getAttribute('maxlength') + ' characters'; }
		var wrap = t.closest('.ae-f');
		if (wrap && t.value.trim()) { wrap.classList.remove('miss'); }
	});
	root.addEventListener('change', function (ev) {
		var t = ev.target;
		if (t.id === 'ae-file') { if (t.files && t.files.length) { addFiles(t.files); } t.value = ''; return; }
		var k = t.getAttribute('data-k');
		if (t.type === 'checkbox' && k) {
			setField(k, t.checked ? 1 : 0);
			if (k === 'contributors_none') {
				var w = $('[data-field="contributors"]');
				if (w && t.checked) { w.classList.remove('miss'); }
			}
			var wrap = t.closest('.ae-f');
			if (wrap && t.checked) { wrap.classList.remove('miss'); }
			return;
		}
		if (t.tagName === 'SELECT' && k) { setField(k, t.value); refreshShown(); return; }
		var mk = t.getAttribute('data-month');
		if (mk) {
			var m = $('[data-month="' + mk + '"][data-part="m"]').value;
			var y = $('[data-month="' + mk + '"][data-part="y"]').value;
			setField(mk, m && y ? y + '-' + m : '');
		}
	});
	// Drag and drop on a computer.
	root.addEventListener('dragover', function (ev) { var d = ev.target.closest && ev.target.closest('[data-drop]'); if (d) { ev.preventDefault(); d.classList.add('over'); } });
	root.addEventListener('dragleave', function (ev) { var d = ev.target.closest && ev.target.closest('[data-drop]'); if (d) { d.classList.remove('over'); } });
	root.addEventListener('drop', function (ev) {
		var d = ev.target.closest && ev.target.closest('[data-drop]');
		if (!d) { return; }
		ev.preventDefault();
		d.classList.remove('over');
		if (ev.dataTransfer && ev.dataTransfer.files.length) { addFiles(ev.dataTransfer.files); }
	});
	window.addEventListener('beforeunload', function (ev) {
		if (S.queue.some(function (q) { return q.state === 'queued' || q.state === 'shrinking' || q.state === 'uploading'; })) {
			ev.preventDefault();
			ev.returnValue = '';
		}
	});

	/* ------------------------------------------------------------------ start */

	(function start() {
		var m = /^#e(\d+)-(details|photos|confirm|done)$/.exec(location.hash);
		if (m) {
			var e = S.entries.filter(function (o) { return o.id === +m[1]; })[0];
			if (e) {
				S.entry = JSON.parse(JSON.stringify(e));
				S.entry.fields = S.entry.fields && !Array.isArray(S.entry.fields) ? S.entry.fields : {};
				S.view = m[2] === 'done' && e.state === 'draft' ? 'confirm' : m[2];
				history.replaceState({ view: S.view, id: e.id }, '', location.hash);
				render();
				return;
			}
		}
		if (B.start && B.start.cat && CATS[B.start.cat] && !locked()) {
			S.cat = B.start.cat; S.stream = CATS[B.start.cat].stream; S.view = 'pick';
		} else if (B.start && B.start.stream && !locked()) {
			S.stream = B.start.stream; S.view = 'pick';
		} else if (location.hash === '#pick' && !locked()) {
			S.view = 'pick';
		} else if (!S.entries.length && !locked()) {
			S.view = 'pick';
		}
		history.replaceState({ view: S.view, id: 0 }, '', S.view === 'pick' ? '#pick' : location.pathname + location.search);
		render();
	}());
}());
