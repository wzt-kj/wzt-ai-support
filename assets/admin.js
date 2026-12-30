/**
 * WZT AI Support - admin page scripts (indexing loop, delete confirm).
 */
(function () {
	'use strict';

	var A = window.WZTAI_ADMIN || {};
	var i18n = A.i18n || {};

	function post(action, extra) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('_wpnonce', A.nonce);
		if (extra) {
			Object.keys(extra).forEach(function (k) { fd.append(k, extra[k]); });
		}
		return fetch(A.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			body: fd
		}).then(function (r) { return r.json(); });
	}

	var indexBtn = document.getElementById('wztai-index-btn');
	var rebuildBtn = document.getElementById('wztai-rebuild-btn');
	var prog = document.getElementById('wztai-index-progress');
	var fill = document.getElementById('wztai-progress-fill');
	var text = document.getElementById('wztai-progress-text');

	function runLoop(force) {
		if (!indexBtn) return;
		indexBtn.disabled = true;
		if (rebuildBtn) rebuildBtn.disabled = true;
		if (prog) prog.style.display = '';
		if (text) text.textContent = i18n.indexing || 'Indexing…';

		function step() {
			post('wztai_index', force ? { force: '1' } : null)
				.then(function (res) {
					if (!res || !res.success) throw new Error('bad response');
					var st = res.data.state || {};
					var total = st.total || 0;
					var done = st.processed || 0;
					var pct = total > 0 ? Math.min(100, Math.round(done * 100 / total)) : (st.phase === 'done' ? 100 : 0);
					if (fill) fill.style.width = pct + '%';
					if (text) {
						text.textContent = done + ' / ' + total + (st.phase === 'done' ? ' · ' + (i18n.done || 'done') : '');
					}
					if (st.phase === 'done') {
						indexBtn.disabled = false;
						if (rebuildBtn) rebuildBtn.disabled = false;
						// Refresh to show updated stats.
						setTimeout(function () { window.location.reload(); }, 600);
						return;
					}
					step();
				})
				.catch(function () {
					if (text) text.textContent = i18n.failed || 'failed';
					indexBtn.disabled = false;
					if (rebuildBtn) rebuildBtn.disabled = false;
				});
		}
		step();
	}

	if (indexBtn) {
		indexBtn.addEventListener('click', function () { runLoop(false); });
	}
	if (rebuildBtn) {
		rebuildBtn.addEventListener('click', function () {
			if (window.confirm(i18n.confirmForce || 'Rebuild?')) runLoop(true);
		});
	}

	document.querySelectorAll('.wztai-del-doc').forEach(function (btn) {
		btn.addEventListener('click', function (e) {
			if (!window.confirm(i18n.confirmDel || 'Delete?')) e.preventDefault();
		});
	});

	/* ---- Custom floating button icon (upload / remove) ---- */

	var DEFAULT_ICON_SVG = '<svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true"><path d="M12 3C6.9 3 2.8 6.6 2.8 11c0 2.2 1 4.2 2.7 5.7-.1 1.2-.6 2.5-1.6 3.5 1.9-.2 3.4-.9 4.4-1.7 1.2.4 2.4.6 3.7.6 5.1 0 9.2-3.6 9.2-8S17.1 3 12 3zm-4 9.2a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4zm4 0a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4zm4 0a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4z"/></svg>';

	var iconFile = document.getElementById('wztai-icon-file');
	var iconUpload = document.getElementById('wztai-icon-upload');
	var iconRemove = document.getElementById('wztai-icon-remove');
	var iconPreview = document.getElementById('wztai-icon-preview');
	var iconMsg = document.getElementById('wztai-icon-msg');

	function iconSetMsg(text, ok) {
		if (!iconMsg) return;
		iconMsg.textContent = text || '';
		iconMsg.className = 'description wztai-icon-msg' + (ok ? ' is-ok' : (text ? ' is-err' : ''));
	}

	function iconSetPreview(url) {
		if (!iconPreview) return;
		iconPreview.innerHTML = url ? '<img src="' + url + '" alt="" />' : DEFAULT_ICON_SVG;
	}

	function iconPost(op, file) {
		var fd = new FormData();
		fd.append('action', 'wztai_icon_action');
		fd.append('op', op);
		fd.append('_wpnonce', A.nonce);
		if (file) fd.append('icon', file);
		return fetch(A.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
			.then(function (r) { return r.json(); });
	}

	if (iconUpload) {
		iconUpload.addEventListener('click', function () {
			if (!iconFile || !iconFile.files || !iconFile.files.length) {
				iconSetMsg(i18n.pickFile || 'Please choose an image first', false);
				return;
			}
			iconUpload.disabled = true;
			iconSetMsg(i18n.uploading || 'Uploading\u2026', true);
			iconPost('upload', iconFile.files[0]).then(function (res) {
				iconUpload.disabled = false;
				if (res && res.success && res.data && res.data.url) {
					iconSetPreview(res.data.url);
					iconFile.value = '';
					iconSetMsg(i18n.uploaded || 'Icon updated', true);
				} else {
					iconSetMsg((res && res.data && res.data.message) || i18n.uploadFail || 'Upload failed', false);
				}
			}).catch(function () {
				iconUpload.disabled = false;
				iconSetMsg(i18n.uploadFail || 'Upload failed', false);
			});
		});
	}

	if (iconRemove) {
		iconRemove.addEventListener('click', function () {
			iconRemove.disabled = true;
			iconPost('remove').then(function (res) {
				iconRemove.disabled = false;
				if (res && res.success) {
					iconSetPreview('');
					if (iconFile) iconFile.value = '';
					iconSetMsg(i18n.removed || 'Default icon restored', true);
				} else {
					iconSetMsg(i18n.uploadFail || 'Failed', false);
				}
			}).catch(function () {
				iconRemove.disabled = false;
				iconSetMsg(i18n.uploadFail || 'Failed', false);
			});
		});
	}

	/* ---- Add documents: multi-file queue, drag & drop, batch submit ---- */

	var dropzone = document.getElementById('wztai-dropzone');
	var docInput = document.getElementById('wztai-doc-files');
	var fileList = document.getElementById('wztai-file-list');
	var addForm = document.querySelector('form.wztai-add-doc');
	var addProg = document.getElementById('wztai-add-progress');
	var addFill = document.getElementById('wztai-add-fill');
	var addText = document.getElementById('wztai-add-text');
	var ALLOWED = ['txt', 'md', 'markdown', 'docx', 'pdf'];
	var queue = [];

	function extOf(name) {
		var m = /\.([a-z0-9]+)$/i.exec(name || '');
		return m ? m[1].toLowerCase() : '';
	}

	function fmtSize(n) {
		n = Number(n) || 0;
		return n >= 1048576 ? (n / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(n / 1024)) + ' KB';
	}

	function renderList() {
		if (!fileList) return;
		fileList.innerHTML = '';
		queue.forEach(function (f, idx) {
			var li = document.createElement('li');
			li.className = 'wztai-file-chip';
			var nm = document.createElement('span');
			nm.className = 'wztai-chip-name';
			nm.textContent = f.name;
			var sz = document.createElement('span');
			sz.className = 'wztai-chip-size';
			sz.textContent = fmtSize(f.size);
			var del = document.createElement('button');
			del.type = 'button';
			del.className = 'wztai-chip-del';
			del.setAttribute('aria-label', 'remove');
			del.textContent = '\u00d7';
			del.addEventListener('click', function () {
				queue.splice(idx, 1);
				renderList();
			});
			li.appendChild(nm);
			li.appendChild(sz);
			li.appendChild(del);
			fileList.appendChild(li);
		});
		fileList.hidden = queue.length === 0;
		if (dropzone) dropzone.classList.toggle('has-files', queue.length > 0);
	}

	function addFiles(list) {
		if (!list) return;
		Array.prototype.forEach.call(list, function (f) {
			if (ALLOWED.indexOf(extOf(f.name)) < 0) return;
			var dup = queue.some(function (q) { return q.name === f.name && q.size === f.size; });
			if (!dup) queue.push(f);
		});
		renderList();
	}

	if (dropzone) {
		dropzone.addEventListener('click', function (e) {
			if (e.target && e.target.id === 'wztai-doc-files') return;
			if (docInput) docInput.click();
		});
		dropzone.addEventListener('keydown', function (e) {
			if ((e.key === 'Enter' || e.key === ' ') && docInput) {
				e.preventDefault();
				docInput.click();
			}
		});
		['dragenter', 'dragover'].forEach(function (ev) {
			dropzone.addEventListener(ev, function (e) {
				e.preventDefault();
				e.stopPropagation();
				dropzone.classList.add('is-over');
			});
		});
		dropzone.addEventListener('dragleave', function (e) {
			e.preventDefault();
			if (!dropzone.contains(e.relatedTarget)) dropzone.classList.remove('is-over');
		});
		dropzone.addEventListener('drop', function (e) {
			e.preventDefault();
			e.stopPropagation();
			dropzone.classList.remove('is-over');
			if (e.dataTransfer && e.dataTransfer.files) addFiles(e.dataTransfer.files);
		});
	}

	if (docInput) {
		docInput.addEventListener('change', function () {
			addFiles(docInput.files);
			docInput.value = '';
		});
	}

	if (addForm) {
		addForm.addEventListener('submit', function (e) {
			e.preventDefault();
			var titleEl = addForm.querySelector('[name=title]');
			var contentEl = addForm.querySelector('[name=content]');
			var content = contentEl ? contentEl.value : '';
			if (!queue.length && !content.trim()) {
				window.alert(i18n.needInput || 'Please choose files or paste content first');
				return;
			}
			var btn = addForm.querySelector('button[type=submit]');
			if (btn) btn.disabled = true;
			if (addProg) addProg.style.display = '';

			var total = Math.max(queue.length, 1);
			var ok = 0;
			var fail = 0;
			var errors = [];

			function setProg(i, name) {
				if (addFill) addFill.style.width = Math.round(i * 100 / total) + '%';
				if (addText) addText.textContent = name ? (i + ' / ' + total + ' \u00b7 ' + name) : (i + ' / ' + total);
			}

			function postOne(fd) {
				return fetch(A.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
					.then(function (r) { return r.json(); });
			}

			function tally(res, fallbackName) {
				if (res && res.success && res.data) {
					(res.data.results || []).forEach(function (r) {
						if (r.ok) {
							ok++;
						} else {
							fail++;
							errors.push(r.name + ': ' + (r.error || 'failed'));
						}
					});
				} else {
					fail++;
					errors.push(fallbackName + ': ' + ((res && res.data && res.data.message) || 'failed'));
				}
			}

			var jobs = [];
			if (queue.length) {
				queue.forEach(function (f, i) {
					jobs.push(function () {
						var fd = new FormData();
						fd.append('action', 'wztai_add_doc');
						fd.append('_wpnonce', A.nonce);
						fd.append('ajax', '1');
						if (queue.length === 1 && titleEl && titleEl.value) fd.append('title', titleEl.value);
						fd.append('files[]', f);
						return postOne(fd).then(function (res) {
							tally(res, f.name);
						}).catch(function () {
							fail++;
							errors.push(f.name + ': network error');
						});
					});
				});
			} else {
				jobs.push(function () {
					var fd = new FormData();
					fd.append('action', 'wztai_add_doc');
					fd.append('_wpnonce', A.nonce);
					fd.append('ajax', '1');
					if (titleEl && titleEl.value) fd.append('title', titleEl.value);
					fd.append('content', content);
					return postOne(fd).then(function (res) {
						tally(res, 'paste');
					}).catch(function () {
						fail++;
						errors.push('network error');
					});
				});
			}

			var cursor = 0;
			function finish() {
				if (addFill) addFill.style.width = '100%';
				if (addText) {
					addText.textContent = (i18n.okWord || 'Done') + ' ' + ok +
						(fail ? ' \u00b7 ' + (i18n.failWord || 'Failed') + ' ' + fail + ' \u00b7 ' + errors.join('; ') : '');
				}
				if (fail === 0) {
					setTimeout(function () { window.location.reload(); }, 700);
				} else if (btn) {
					btn.disabled = false;
				}
			}
			function next() {
				if (cursor >= jobs.length) {
					finish();
					return;
				}
				var fn = jobs[cursor];
				setProg(cursor, queue[cursor] ? queue[cursor].name : '');
				cursor++;
				fn().then(function () {
					setProg(cursor, '');
					next();
				});
			}
			setProg(0, '');
			next();
		});
	}
})();