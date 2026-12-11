/* EFBTS Team office: sign in with an email code, add/view/download/remove documents. Same layout as the prototype. */
(function () {
	'use strict';
	var root = document.getElementById('team-office');
	if (!root) return;
	var cfg = JSON.parse(root.getAttribute('data-config') || '{}');
	var me = null, docs = [], loading = true, busy = false, err = '', note = '';
	var email = '', code = '', codeSent = false, previewCode = null;
	var upName = '', upKind = (cfg.kinds || ['Other'])[0], upFile = null;
	var filter = 'All', q = '', sort = 'alpha', viewing = null;

	function h(tag, attrs, kids) {
		var el = document.createElement(tag);
		if (attrs) Object.keys(attrs).forEach(function (k) {
			var v = attrs[k];
			if (v == null || v === false) return;
			if (k === 'class') el.className = v;
			else if (k.slice(0, 2) === 'on') el.addEventListener(k.slice(2), v);
			else if (k === 'text') el.textContent = v;
			else if (k === 'value') el.value = v;
			else el.setAttribute(k, v === true ? '' : v);
		});
		(kids || []).forEach(function (c) { if (c != null && c !== false) el.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
		return el;
	}
	function size(b) { return b < 1024 ? b + ' B' : b < 1048576 ? Math.max(1, Math.round(b / 1024)) + ' KB' : (b / 1048576).toFixed(1) + ' MB'; }
	function day(iso) { try { return new Date(iso).toLocaleDateString('en-CA', { month: 'short', day: 'numeric', year: 'numeric' }); } catch (e) { return ''; } }

	function api(path, body, isForm) {
		var headers = {};
		if (cfg.nonce) headers['X-WP-Nonce'] = cfg.nonce;
		if (me && me.csrf) headers['X-EFBTS-CSRF'] = me.csrf;
		if (body && !isForm) headers['Content-Type'] = 'application/json';
		return fetch(cfg.api + path, { method: body ? 'POST' : 'GET', headers: headers, body: body ? (isForm ? body : JSON.stringify(body)) : undefined, credentials: 'same-origin', cache: 'no-store' })
			.then(function (r) {
				return r.json().catch(function () { return {}; }).then(function (j) {
					if (!r.ok) throw new Error(j && j.message ? j.message : (r.status === 413 ? 'That file is over ' + cfg.maxMb + ' MB.' : "That didn't work. Try again."));
					return j;
				});
			});
	}
	function take(j) { if ('me' in j) me = j.me; if (j.docs) docs = j.docs; }
	function run(p, after) {
		busy = true; err = ''; render();
		return p.then(function (j) { take(j); if (after) after(j); }).catch(function (e) { err = e.message; }).then(function () { busy = false; render(); });
	}

	function signIn() {
		var form = h('form', { class: 'max-w-md rounded-lg border border-line bg-card p-4', novalidate: true, onsubmit: function (e) {
			e.preventDefault();
			if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) { err = 'Use your ' + cfg.domain + ' email.'; render(); return; }
			if (!codeSent) {
				run(api('/code', { email: email.trim() }), function (j) { codeSent = true; previewCode = j.previewCode || null; note = j.mailed ? 'Code sent. Check your email.' : ''; setTimeout(function () { var c = root.querySelector('input[name=code]'); if (c) c.focus(); }, 30); });
			} else {
				run(api('/signin', { email: email.trim(), code: code.trim() }), function () { codeSent = false; code = ''; previewCode = null; note = ''; });
			}
		} }, [
			h('h2', { class: 'display text-2xl', text: 'Sign in' }),
			h('p', { class: 'mt-1 text-sm text-muted', text: 'Use your ' + cfg.domain + ' email. A code is sent there.' }),
			h('label', { class: 'mt-4 block text-sm font-semibold' }, ['Email', h('input', { class: 'field mt-1', type: 'email', name: 'email', autocomplete: 'email', required: true, value: email, oninput: function (e) { email = e.target.value; if (codeSent) { codeSent = false; previewCode = null; render(); var i = root.querySelector('input[name=email]'); if (i) { i.focus(); i.setSelectionRange(i.value.length, i.value.length); } } } })]),
			codeSent ? h('label', { class: 'mt-3 block text-sm font-semibold' }, ['Code', h('input', { class: 'field mt-1', name: 'code', inputmode: 'numeric', autocomplete: 'one-time-code', maxlength: '6', required: true, value: code, oninput: function (e) { code = e.target.value; } })]) : null,
			previewCode ? h('p', { class: 'mt-3 text-sm font-semibold', 'data-preview-code': previewCode }, ['Your code is ', previewCode]) : null,
			note ? h('p', { class: 'mt-3 text-sm text-muted', role: 'status', text: note }) : null,
			h('button', { class: 'btn btn-ember mt-4', type: 'submit', disabled: busy, text: busy ? 'Working…' : codeSent ? 'Sign in' : 'Send code' })
		]);
		return form;
	}

	function uploader() {
		var input = h('input', { class: 'sr-only', type: 'file', name: 'file', id: 'efbts-office-file', accept: cfg.accept, tabindex: '-1', onchange: function (e) {
			upFile = e.target.files && e.target.files[0] || null;
			if (upFile && !upName) upName = upFile.name.replace(/\.[^.]+$/, '');
			if (upFile && upFile.size > cfg.maxMb * 1048576) { err = 'That file is over ' + cfg.maxMb + ' MB.'; upFile = null; }
			render();
		} });
		return h('form', { class: 'mt-4 rounded-lg border border-line bg-card p-4', novalidate: true, onsubmit: function (e) {
			e.preventDefault();
			if (!upFile) { err = 'Choose a file.'; render(); return; }
			var fd = new FormData();
			fd.append('name', upName); fd.append('kind', upKind); fd.append('file', upFile);
			run(api('/upload', fd, true), function () { upName = ''; upFile = null; note = 'Uploaded.'; });
		} }, [
			h('h2', { class: 'display text-2xl', text: 'Add a document' }),
			h('div', { class: 'mt-3 grid gap-3 sm:grid-cols-2' }, [
				h('label', { class: 'block text-sm font-semibold' }, ['Name', h('input', { class: 'field mt-1', name: 'name', value: upName, maxlength: '160', oninput: function (e) { upName = e.target.value; } })]),
				h('label', { class: 'block text-sm font-semibold' }, ['Kind', h('select', { class: 'field mt-1', name: 'kind', onchange: function (e) { upKind = e.target.value; } }, (cfg.kinds || []).map(function (k) { var o = h('option', { value: k, text: k }); if (k === upKind) o.selected = true; return o; }))])
			]),
			h('div', { class: 'mt-3' }, [
				input,
				h('button', { type: 'button', class: 'btn btn-navy', onclick: function () { input.click(); }, text: 'Choose file' }),
				h('p', { class: 'mt-2 text-sm font-semibold', 'data-file-name': true, text: upFile ? upFile.name + ' · ' + size(upFile.size) : 'No file chosen' })
			]),
			h('p', { class: 'mt-2 text-sm text-muted', text: 'Up to ' + cfg.maxMb + ' MB. PDF, Word, or a picture.' }),
			h('p', { class: 'mt-1 text-sm text-muted', text: 'Uploaded by ' + (me ? me.email : '') }),
			h('button', { class: 'btn btn-ember mt-4', type: 'submit', disabled: busy, text: busy ? 'Saving…' : 'Upload' })
		]);
	}

	function shelf() {
		var kinds = ['All'].concat(cfg.kinds || []);
		var needle = q.trim().toLowerCase();
		var list = docs.filter(function (d) { return (filter === 'All' || d.kind === filter) && (!needle || d.title.toLowerCase().indexOf(needle) >= 0); });
		list.sort(function (a, b) {
			if (sort === 'date') return b.at < a.at ? -1 : b.at > a.at ? 1 : 0;
			if (sort === 'size') return b.size - a.size;
			return a.title.localeCompare(b.title, 'en', { sensitivity: 'base' });
		});
		var sel = h('select', { class: 'field mt-1', name: 'sort', onchange: function (e) { sort = e.target.value; render(); } }, [['alpha', 'Alphabetical'], ['date', 'Date uploaded'], ['size', 'File size']].map(function (o) { var el = h('option', { value: o[0], text: o[1] }); if (o[0] === sort) el.selected = true; return el; }));
		return h('div', null, [
			h('div', { class: 'mt-4 flex flex-col gap-3 sm:flex-row sm:items-center' }, [
				h('div', { class: 'flex flex-wrap gap-2', role: 'group', 'aria-label': 'Filter by kind' }, kinds.map(function (k) {
					return h('button', { type: 'button', class: k === filter ? 'btn btn-navy' : 'btn btn-line', 'aria-pressed': k === filter ? 'true' : 'false', onclick: function () { filter = k; render(); }, text: k });
				})),
				h('label', { class: 'min-w-0 flex-1 text-sm font-semibold' }, [h('span', { class: 'sr-only', text: 'Search documents' }), h('input', { class: 'field', type: 'search', name: 'q', placeholder: 'Search by name', value: q, oninput: function (e) { q = e.target.value; renderList(); } })])
			]),
			h('div', { class: 'mt-3' }, [h('label', { class: 'block max-w-xs text-sm font-semibold' }, ['Sort by', sel])]),
			h('ul', { class: 'mt-4 divide-y divide-line border-y border-line', 'data-office-list': true }, listItems(list))
		]);
	}
	function listItems(list) {
		if (!docs.length) return [h('li', { class: 'py-3 text-sm text-muted', text: 'Nothing filed yet.' })];
		if (!list.length) return [h('li', { class: 'py-3 text-sm text-muted', text: 'Nothing matches that.' })];
		return list.map(function (d) {
			return h('li', { class: 'flex flex-wrap items-baseline justify-between gap-2 py-3', 'data-doc': d.id }, [
				h('div', { class: 'min-w-0' }, [
					h('p', { class: 'font-semibold break-words', text: d.title }),
					h('p', { class: 'text-sm text-muted', text: d.kind + ' · ' + size(d.size) + ' · ' + day(d.at) + ' · Uploaded by ' + d.by })
				]),
				h('div', { class: 'flex gap-3 text-sm font-semibold' }, [
					h('button', { type: 'button', class: 'underline underline-offset-4', onclick: function () { viewing = d; render(); }, text: 'View' }),
					h('a', { class: 'underline underline-offset-4', href: d.download, download: '', text: 'Download' }),
					d.canRemove ? h('button', { type: 'button', class: 'text-ember underline underline-offset-4', onclick: function () {
						if (!window.confirm('Remove “' + d.title + '”? This cannot be undone.')) return;
						run(api('/remove', { id: d.id }), function () { note = 'Removed.'; });
					}, text: 'Remove' }) : null
				])
			]);
		});
	}
	function renderList() {
		var ul = root.querySelector('[data-office-list]');
		if (!ul) return;
		var needle = q.trim().toLowerCase();
		var list = docs.filter(function (d) { return (filter === 'All' || d.kind === filter) && (!needle || d.title.toLowerCase().indexOf(needle) >= 0); });
		list.sort(function (a, b) {
			if (sort === 'date') return b.at < a.at ? -1 : b.at > a.at ? 1 : 0;
			if (sort === 'size') return b.size - a.size;
			return a.title.localeCompare(b.title, 'en', { sensitivity: 'base' });
		});
		ul.innerHTML = '';
		listItems(list).forEach(function (li) { ul.appendChild(li); });
	}

	function viewer() {
		var d = viewing;
		var isImg = /^image\//.test(d.mime), isPdf = d.ext === 'pdf';
		var body = isImg ? h('img', { src: d.view, alt: d.title, class: 'mx-auto max-h-[80vh] max-w-full object-contain' })
			: isPdf ? h('iframe', { src: d.view, title: d.title, class: 'min-h-0 w-full flex-1 rounded-lg bg-paper' })
			: h('div', { class: 'grid flex-1 place-items-center' }, [h('div', { class: 'text-center' }, [h('p', { class: 'text-paper', text: 'This kind of file needs to be downloaded to open.' }), h('a', { class: 'btn btn-ember mt-4', href: d.download, download: '', text: 'Download' })])]);
		return h('div', { class: 'efbts-viewer', role: 'dialog', 'aria-modal': 'true', 'aria-label': d.title }, [
			h('div', { class: 'mb-3 flex items-center justify-between gap-3 text-paper' }, [
				h('p', { class: 'min-w-0 truncate font-semibold', text: d.title }),
				h('button', { type: 'button', class: 'btn btn-line-light', 'data-viewer-close': true, onclick: function () { viewing = null; render(); }, text: 'Close' })
			]),
			body
		]);
	}

	function render() {
		var y = window.scrollY;
		root.innerHTML = '';
		if (cfg.preview) root.appendChild(h('p', { class: 'efbts-preview-banner mb-4', 'data-preview-banner': true }, [h('strong', { text: 'Preview mode. ' }), 'Sign-in codes are shown on screen here. On the live site they are only emailed.']));
		if (err) root.appendChild(h('p', { class: 'mb-4 text-sm font-semibold text-ember', role: 'alert', text: err }));
		if (loading) { root.appendChild(h('p', { class: 'text-muted', text: 'Loading…' })); return; }
		if (!me) { root.appendChild(signIn()); }
		else {
			root.appendChild(h('div', null, [
				h('div', { class: 'flex flex-wrap items-center justify-between gap-3' }, [
					h('p', { class: 'text-sm font-semibold break-all', text: me.email }),
					h('button', { type: 'button', class: 'text-sm font-semibold underline underline-offset-4', onclick: function () {
						run(api('/signout', {}), function () { me = null; docs = []; note = ''; });
					}, text: 'Sign out' })
				]),
				note ? h('p', { class: 'mt-2 text-sm text-muted', role: 'status', text: note }) : null,
				uploader(),
				shelf()
			]));
		}
		if (viewing) root.appendChild(viewer());
		document.documentElement.style.overflow = viewing ? 'hidden' : '';
		window.scrollTo(0, y);
		if (viewing) setTimeout(function () { var c = root.querySelector('[data-viewer-close]'); if (c) c.focus(); }, 30);
	}

	document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && viewing) { viewing = null; render(); } });

	api('', null).then(take).catch(function (e) { err = e.message; }).then(function () { loading = false; render(); });
	render();
})();
