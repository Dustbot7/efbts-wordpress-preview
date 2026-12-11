/* EFBTS ranking ballot. Builds the same layout as the prototype: tabs, sticky "Tap your Nth." bar, photo cards,
   "Save it" (email + code), "Vote saved!" sheet with live standings. */
(function () {
	'use strict';
	var root = document.getElementById('gala-vote');
	if (!root) return;
	var cfg = JSON.parse(root.getAttribute('data-config') || '{}');
	var state = JSON.parse(root.getAttribute('data-state') || '{}');
	var picks = [];          // participant ids in order
	var tab = 'rank';        // 'rank' | 'standings'
	var busy = false, err = '', note = '';
	var email = '', code = '', codeSent = false, previewCode = null;
	var expanded = null, saved = false, savedSheet = false;

	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		if (attrs) Object.keys(attrs).forEach(function (k) {
			var v = attrs[k];
			if (v == null || v === false) return;
			if (k === 'class') el.className = v;
			else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
			else if (k === 'text') el.textContent = v;
			else el.setAttribute(k, v === true ? '' : v);
		});
		(kids || []).forEach(function (c) { if (c != null && c !== false) el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
		return el;
	}
	function ord(n) { var t = n % 10, c = n % 100; return n + (t === 1 && c !== 11 ? 'st' : t === 2 && c !== 12 ? 'nd' : t === 3 && c !== 13 ? 'rd' : 'th'); }
	function badge(place) {
		var top = place <= 3;
		return h('span', { class: 'efbts-badge ' + (top ? 'efbts-badge--' + place + ' efbts-badge--big' : 'efbts-badge--n efbts-badge--small'), 'aria-label': ord(place) + ' place', text: top ? ord(place) : String(place) });
	}
	function parts() { return state.participants || []; }
	function places() { return state.places || Math.min(10, parts().length); }
	function byId(id) { for (var i = 0; i < parts().length; i++) if (parts()[i].id === id) return parts()[i]; return null; }
	function done() { return picks.length >= places(); }

	function api(path, body) {
		return fetch(cfg.api + path, {
			method: body ? 'POST' : 'GET',
			headers: body ? { 'Content-Type': 'application/json' } : {},
			body: body ? JSON.stringify(body) : undefined,
			credentials: 'omit',
			cache: 'no-store'
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (j) {
				if (!r.ok) throw new Error(j && j.message ? j.message : 'The ballot did not save. Try again.');
				return j;
			});
		});
	}

	function standings(compact) {
		var res = state.results || [];
		var lead = res.length ? res[0].points : 0;
		if (compact) {
			return h('ol', { class: 'mt-4 max-h-64 space-y-2 overflow-y-auto' }, res.map(function (r, i) {
				return h('li', { class: 'flex items-center justify-between gap-3 font-semibold' }, [
					h('span', { class: 'flex min-w-0 items-center gap-3' }, [badge(i + 1), h('span', { class: 'truncate', text: r.label })]),
					h('span', { class: 'text-sm', text: r.points + ' ' + (r.points === 1 ? 'pt' : 'pts') })
				]);
			}));
		}
		var items = res.map(function (r, i) {
			var first = i === 0 && r.points > 0;
			var extra = r.points > 0 && lead > r.points ? ' · ' + (lead - r.points) + ' behind' : first ? ' · In the lead' : '';
			return h('li', { class: 'flex items-center gap-3 rounded-lg border p-2 ' + (first ? 'border-ember bg-navy text-paper' : 'border-line bg-card') }, [
				badge(i + 1),
				r.image ? h('img', { src: r.image, alt: '', class: 'h-12 w-9 shrink-0 rounded-md object-cover object-[center_32%]' }) : null,
				h('div', { class: 'min-w-0 flex-1' }, [
					h('p', { class: 'truncate font-semibold', text: r.label }),
					h('p', { class: 'text-sm ' + (first ? 'text-mist' : 'text-muted'), text: r.points + ' ' + (r.points === 1 ? 'pt' : 'pts') + extra })
				])
			]);
		});
		var n = state.ballots || 0;
		items.push(h('p', { class: 'pt-1 text-sm text-muted', text: n + ' ' + (n === 1 ? 'ballot' : 'ballots') }));
		return h('ol', { id: 'gala-standings', class: 'mt-4 space-y-2' }, items);
	}

	function ranking() {
		var wrap = h('div', { class: 'mt-4' });
		var bar;
		if (saved) bar = h('p', { class: 'display text-xl sm:text-2xl', text: 'Vote saved.' });
		else if (done()) bar = h('button', { type: 'button', class: 'btn btn-ember w-full', disabled: busy, onclick: function () {
			var f = document.getElementById('vote-save');
			if (f) { f.scrollIntoView({ behavior: 'smooth', block: 'center' }); var i = f.querySelector('input'); if (i) setTimeout(function () { i.focus({ preventScroll: true }); }, 350); }
		}, text: busy ? 'Saving…' : 'Save my ranking' });
		else bar = h('p', { class: 'display text-xl sm:text-2xl', 'aria-live': 'polite', text: 'Tap your ' + ord(picks.length + 1) + '.' });
		wrap.appendChild(h('div', { class: 'efbts-vote-sticky sticky top-16 z-30 border-b border-line bg-paper py-2 sm:top-20' }, [bar]));
		if (places() < parts().length && !saved) wrap.appendChild(h('p', { class: 'mt-2 text-sm text-muted', text: 'Pick your top ' + places() + '. Tap a picked card again to take it off.' }));

		wrap.appendChild(h('ul', { class: 'mt-3 grid grid-cols-2 gap-3' }, parts().map(function (p) {
			var idx = picks.indexOf(p.id), on = idx >= 0;
			return h('li', { class: 'relative min-w-0' }, [
				h('button', { type: 'button', class: 'efbts-vote-card w-full overflow-hidden rounded-lg border border-line bg-card text-left', 'aria-pressed': on ? 'true' : 'false', disabled: saved,
					'aria-label': p.label + (on ? ', your ' + ord(idx + 1) + '. Tap to take off.' : ''),
					onclick: function () {
						if (saved) return;
						err = '';
						if (on) picks.splice(idx, 1);
						else if (!done()) picks.push(p.id);
						render();
					} }, [
					h('span', { class: 'relative block' }, [
						p.image ? h('img', { src: p.image, alt: '', class: 'aspect-[3/4] w-full object-cover object-[center_32%]', loading: 'lazy' })
							: h('span', { class: 'grid aspect-[3/4] place-items-center bg-foam text-3xl font-bold text-navy', text: p.label.slice(0, 1) }),
						on ? h('span', { class: 'absolute left-2 top-2' }, [badge(idx + 1)]) : null
					]),
					h('span', { class: 'block truncate px-2 py-2 font-semibold', text: p.label })
				]),
				h('button', { type: 'button', class: 'absolute top-2 right-2 rounded-md bg-navy/80 px-2 py-1 text-xs font-bold text-paper', 'aria-label': 'Expand photo of ' + p.label, onclick: function () { expanded = p.id; render(); }, text: 'Expand' })
			]);
		})));

		if (done() && !saved) {
			var f = h('form', { id: 'vote-save', class: 'mt-4 rounded-lg border border-line bg-card p-4', novalidate: true, onsubmit: function (e) { e.preventDefault(); codeSent ? submit() : sendCode(); } }, [
				h('h3', { class: 'display text-2xl', text: 'Save it' }),
				h('p', { class: 'mt-1 text-sm text-muted', text: 'One vote per email.' }),
				h('label', { class: 'mt-3 block text-sm font-semibold' }, ['Email', h('input', { class: 'field mt-1', type: 'email', name: 'email', autocomplete: 'email', required: true, value: email, oninput: function (e) { email = e.target.value; if (codeSent) { codeSent = false; previewCode = null; code = ''; render(); } } })]),
				codeSent ? h('label', { class: 'mt-3 block text-sm font-semibold' }, ['Code', h('input', { class: 'field mt-1', name: 'code', inputmode: 'numeric', autocomplete: 'one-time-code', required: true, maxlength: '6', value: code, oninput: function (e) { code = e.target.value; } })]) : null,
				previewCode ? h('p', { class: 'mt-3 text-sm font-semibold', 'data-preview-code': previewCode }, ['Your code is ', previewCode]) : null,
				note ? h('p', { class: 'mt-3 text-sm text-muted', role: 'status', text: note }) : null,
				h('button', { class: 'btn btn-ember mt-4', type: 'submit', disabled: busy, text: busy ? 'Saving…' : codeSent ? 'Verify and save' : 'Send code' })
			]);
			wrap.appendChild(f);
		}
		return wrap;
	}

	function sendCode() {
		if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) { err = 'Enter a valid email address.'; render(); return; }
		busy = true; err = ''; note = ''; render();
		api('/code', { email: email.trim() }).then(function (j) {
			codeSent = true; previewCode = j.previewCode || null;
			note = j.mailed ? 'Code sent. Check your email.' : '';
		}).catch(function (e) { err = e.message; }).then(function () { busy = false; render(); focusLater('input[name=code]'); });
	}
	function submit() {
		busy = true; err = ''; render();
		api('/submit', { email: email.trim(), code: code.trim(), order: picks.slice(0, places()) }).then(function (j) {
			state = j; saved = true; savedSheet = true; previewCode = null; note = '';
		}).catch(function (e) { err = e.message; }).then(function () { busy = false; render(); if (savedSheet) focusLater('[data-vote-gotit]'); });
	}
	function focusLater(sel) { setTimeout(function () { var el = root.querySelector(sel) || document.querySelector(sel); if (el) el.focus(); }, 30); }

	function modals() {
		var out = [];
		if (expanded != null) {
			var p = byId(expanded);
			if (p) out.push(h('div', { class: 'efbts-modal', role: 'dialog', 'aria-modal': 'true', 'aria-label': p.label, onclick: function (e) { if (e.target === e.currentTarget) { expanded = null; render(); } } }, [
				h('div', { class: 'relative w-full max-w-md' }, [
					p.image ? h('img', { src: p.image, alt: p.label, class: 'max-h-[80vh] w-full rounded-lg object-contain' }) : h('div', { class: 'grid h-80 place-items-center rounded-lg bg-foam text-5xl font-bold text-navy', text: p.label.slice(0, 1) }),
					h('p', { class: 'mt-3 text-center text-lg font-semibold text-paper', text: p.label }),
					h('button', { type: 'button', class: 'btn btn-ember mt-4 w-full', 'data-vote-close': true, onclick: function () { expanded = null; render(); }, text: 'Close' })
				])
			]));
		}
		if (savedSheet) {
			out.push(h('div', { class: 'efbts-modal efbts-modal--sheet', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'vote-saved-title' }, [
				h('div', { class: 'w-full max-w-md rounded-lg bg-paper p-6 text-ink shadow-lg' }, [
					h('p', { class: 'eyebrow', text: cfg.eyebrow || '' }),
					h('h2', { id: 'vote-saved-title', class: 'display mt-2 text-3xl', text: 'Vote saved!' }),
					h('p', { class: 'mt-2 text-muted', text: 'Your ranking is in. Here is the room right now.' }),
					standings(true),
					h('button', { type: 'button', class: 'btn btn-ember mt-6 w-full', 'data-vote-gotit': true, onclick: function () { savedSheet = false; tab = 'standings'; render(); }, text: 'Got it' })
				])
			]));
		}
		return out;
	}

	function render() {
		var y = window.scrollY;
		root.innerHTML = '';
		if (err) root.appendChild(h('p', { class: 'text-sm font-semibold text-ember', role: 'alert', text: err }));
		if (!parts().length) { root.appendChild(h('p', { class: 'text-muted', 'data-vote-empty': true, text: cfg.empty })); return; }
		if (!state.open) {
			root.appendChild(h('p', { class: 'text-muted', text: state.closedText }));
			root.appendChild(standings(false));
			return;
		}
		root.appendChild(h('div', null, [
			h('div', { class: 'grid grid-cols-2 gap-2', role: 'tablist' }, [
				h('button', { type: 'button', role: 'tab', 'aria-selected': tab === 'rank' ? 'true' : 'false', class: 'min-h-11 rounded-lg border text-sm font-bold ' + (tab === 'rank' ? 'border-navy bg-navy text-paper' : 'border-line bg-card'), onclick: function () { tab = 'rank'; render(); }, text: 'Your ranking' }),
				h('button', { type: 'button', role: 'tab', 'aria-selected': tab === 'standings' ? 'true' : 'false', class: 'min-h-11 rounded-lg border text-sm font-bold ' + (tab === 'standings' ? 'border-navy bg-navy text-paper' : 'border-line bg-card'), onclick: function () { tab = 'standings'; refresh(); }, text: 'Live standings' })
			]),
			tab === 'standings' ? standings(false) : ranking()
		]));
		modals().forEach(function (m) { root.appendChild(m); });
		document.documentElement.style.overflow = (expanded != null || savedSheet) ? 'hidden' : '';
		window.scrollTo(0, y);
		if (expanded != null) focusLater('[data-vote-close]');
	}

	function refresh() {
		render();
		api('', null).then(function (j) {
			var keep = {}; (j.participants || []).forEach(function (p) { keep[p.id] = 1; });
			picks = picks.filter(function (id) { return keep[id]; });
			state = j; render();
		}).catch(function () {});
	}

	document.addEventListener('keydown', function (e) {
		if (e.key !== 'Escape') return;
		if (expanded != null) { expanded = null; render(); }
		else if (savedSheet) { savedSheet = false; tab = 'standings'; render(); }
	});

	render();
	refresh();
	setInterval(function () { if (tab === 'standings' && !document.hidden) refresh(); }, 20000);
})();
