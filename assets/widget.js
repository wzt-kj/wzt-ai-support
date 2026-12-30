/**
 * WZT AI Support - front-end chat widget.
 * Floating bubble (wp_footer container #wztai-root) and inline mode
 * ([wztai_chatbot] shortcode container .wztai-inline).
 *
 * Real-time feedback features:
 * - Request timeout (AbortController) so a hung connection never leaves
 *   the user staring at a spinner forever.
 * - Failed messages get a "Retry" button; the question is kept.
 * - Conversation history is persisted in sessionStorage so a page
 *   refresh does not lose the chat.
 * - Online/offline awareness: input is disabled with a hint when the
 *   browser reports no network.
 * - Last N turns are sent to the server as `history` for multi-turn
 *   context (used by API mode).
 */
(function () {
	'use strict';

	var CFG = window.WZTAI_CFG || { restUrl: '', nonce: '' };
	var CFG_PROMISE = null;

	var TIMEOUT_MS = 30000;      // hard client-side timeout per request
	var MAX_HISTORY = 6;         // turns sent to server (user+assistant pairs)
	var MAX_MSGS = 60;           // DOM message cap to avoid unbounded growth
	var STORE_KEY = 'wztai_history';
	var DEFAULT_FAB_SVG = '<svg viewBox="0 0 24 24" width="26" height="26" fill="#fff" aria-hidden="true"><path d="M12 3C6.9 3 2.8 6.6 2.8 11c0 2.2 1 4.2 2.7 5.7-.1 1.2-.6 2.5-1.6 3.5 1.9-.2 3.4-.9 4.4-1.7 1.2.4 2.4.6 3.7.6 5.1 0 9.2-3.6 9.2-8S17.1 3 12 3zm-4 9.2a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4zm4 0a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4zm4 0a1.2 1.2 0 1 1 0-2.4 1.2 1.2 0 0 1 0 2.4z"/></svg>';

	function loadConfig() {
		if (CFG_PROMISE) return CFG_PROMISE;
		CFG_PROMISE = fetch(CFG.restUrl + 'config', { credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.catch(function () { return {}; });
		return CFG_PROMISE;
	}

	function sessionId() {
		try {
			var id = sessionStorage.getItem('wztai_sid');
			if (!id) {
				id = 's' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
				sessionStorage.setItem('wztai_sid', id);
			}
			return id;
		} catch (e) {
			return 's' + Date.now().toString(36);
		}
	}

	/* ------------------------------------------------------------------
	 * Conversation persistence (sessionStorage; per browser tab).
	 * Stored shape: [{role:'user'|'assistant', text, sources?}]
	 * ---------------------------------------------------------------- */

	function storeAvailable() {
		try {
			var k = '__wztai_probe__';
			sessionStorage.setItem(k, '1');
			sessionStorage.removeItem(k);
			return true;
		} catch (e) {
			return false;
		}
	}

	function loadHistory() {
		if (!storeAvailable()) return [];
		try {
			var raw = sessionStorage.getItem(STORE_KEY);
			if (!raw) return [];
			var arr = JSON.parse(raw);
			return Array.isArray(arr) ? arr : [];
		} catch (e) {
			return [];
		}
	}

	function saveHistory(list) {
		if (!storeAvailable()) return;
		try {
			sessionStorage.setItem(STORE_KEY, JSON.stringify(list.slice(-MAX_MSGS)));
		} catch (e) { /* quota or privacy mode: degrade silently */ }
	}

	function clearHistory() {
		if (!storeAvailable()) return;
		try { sessionStorage.removeItem(STORE_KEY); } catch (e) {}
	}

	/** Convert stored messages to API `history` format (last N turns). */
	function toApiHistory(list) {
		var out = [];
		for (var i = 0; i < list.length; i++) {
			var m = list[i];
			if (m.role === 'user' || m.role === 'assistant') {
				out.push({ role: m.role, content: m.text });
			}
		}
		return out.slice(-MAX_HISTORY * 2);
	}

	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text !== undefined) n.textContent = text;
		return n;
	}

	function ChatUI(container, cfg, opts) {
		this.container = container;
		this.cfg = cfg || {};
		this.opts = opts || {};
		this.busy = false;
		this.history = loadHistory();   // persisted conversation
		this.build();
	}

	ChatUI.prototype.t = function (key, fallback) {
		var i18n = this.cfg.i18n || {};
		return i18n[key] || fallback;
	};

	ChatUI.prototype.build = function () {
		var self = this;
		this.container.innerHTML = '';

		this.panel = el('div', 'wztai-panel' + (this.opts.inline ? ' is-inline' : ''));
		this.panel.setAttribute('role', 'dialog');
		this.panel.setAttribute('aria-label', this.cfg.botName || 'AI Support');

		// Header
		var header = el('div', 'wztai-header');
		var titleBox = el('div', 'wztai-titlebox');
		var title = el('div', 'wztai-title', this.cfg.botName || 'AI Support');
		var status = el('div', 'wztai-status');
		titleBox.appendChild(title);
		titleBox.appendChild(status);
		this.statusEl = status;
		header.appendChild(titleBox);
		if (!this.opts.inline) {
			var close = el('button', 'wztai-close', '\u00d7');
			close.type = 'button';
			close.setAttribute('aria-label', this.t('close', 'Close'));
			close.addEventListener('click', function () { self.hide(); });
			header.appendChild(close);
		}
		this.panel.appendChild(header);

		// Offline banner
		this.offlineBar = el('div', 'wztai-offline', this.t('offline', 'Network unavailable. Please check your connection.'));
		this.offlineBar.style.display = 'none';
		this.panel.appendChild(this.offlineBar);

		// Messages
		this.msgs = el('div', 'wztai-msgs');
		this.panel.appendChild(this.msgs);

		// Restore persisted conversation, or show the welcome message.
		if (this.history.length) {
			for (var i = 0; i < this.history.length; i++) {
				var m = this.history[i];
				var wrap = this.addMsg(m.role, m.text);
				if (m.role === 'assistant' && m.sources && m.sources.length) {
					this.addSources(wrap, m.sources);
				}
			}
			this.trimMessages();
		} else {
			this.addMsg('assistant', this.cfg.welcome || '');
		}

		// Input row
		var row = el('div', 'wztai-row');
		this.input = el('textarea', 'wztai-input');
		this.input.rows = 1;
		this.input.placeholder = this.t('placeholder', 'Type your question\u2026');
		var send = el('button', 'wztai-send', this.t('send', 'Send'));
		send.type = 'button';
		this.sendBtn = send;
		var self2 = this;
		send.addEventListener('click', function () { self2.send(); });
		this.input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && !e.shiftKey) {
				e.preventDefault();
				self2.send();
			}
		});
		// Auto-grow textarea.
		this.input.addEventListener('input', function () {
			self2.input.style.height = 'auto';
			self2.input.style.height = Math.min(self2.input.scrollHeight, 96) + 'px';
		});
		row.appendChild(this.input);
		row.appendChild(send);
		this.panel.appendChild(row);

		this.container.appendChild(this.panel);

		// Network state listeners.
		var netHandler = function () { self2.updateNetworkUI(); };
		window.addEventListener('online', netHandler);
		window.addEventListener('offline', netHandler);
		this.updateNetworkUI();
	};

	/** Show/hide the offline banner and disable input accordingly. */
	ChatUI.prototype.updateNetworkUI = function () {
		var offline = (typeof navigator.onLine === 'boolean') && !navigator.onLine;
		this.offlineBar.style.display = offline ? '' : 'none';
		this.setSendEnabled(!offline && !this.busy);
		if (offline) {
			this.setStatus(this.t('offlineShort', 'Offline'), 'is-offline');
		} else if (!this.busy) {
			this.setStatus(this.t('onlineShort', 'Online'), 'is-online');
		}
	};

	ChatUI.prototype.setStatus = function (text, cls) {
		this.statusEl.textContent = text || '';
		this.statusEl.className = 'wztai-status' + (cls ? ' ' + cls : '');
	};

	ChatUI.prototype.setSendEnabled = function (enabled) {
		this.sendBtn.disabled = !enabled;
		this.input.disabled = !enabled;
	};

	ChatUI.prototype.addMsg = function (role, text) {
		var wrap = el('div', 'wztai-msg is-' + role);
		var bubble = el('div', 'wztai-bubble');
		bubble.textContent = text;
		wrap.appendChild(bubble);
		this.msgs.appendChild(wrap);
		this.trimMessages();
		this.scrollBottom();
		return wrap;
	};

	/** Keep only the newest MAX_MSGS message rows. */
	ChatUI.prototype.trimMessages = function () {
		var rows = this.msgs.querySelectorAll('.wztai-msg');
		var excess = rows.length - MAX_MSGS;
		for (var i = 0; i < excess; i++) {
			this.msgs.removeChild(rows[i]);
		}
	};

	ChatUI.prototype.addSources = function (wrap, sources) {
		if (!sources || !sources.length) return;
		var box = el('div', 'wztai-sources');
		box.appendChild(el('div', 'wztai-sources-title', this.t('sources', 'Sources')));
		sources.forEach(function (s) {
			var item;
			if (s.url) {
				item = el('a', 'wztai-source', s.title);
				item.href = s.url;
				item.target = '_blank';
				item.rel = 'noopener nofollow';
			} else {
				item = el('span', 'wztai-source', s.title);
			}
			box.appendChild(item);
		});
		wrap.appendChild(box);
		this.scrollBottom();
	};

	ChatUI.prototype.scrollBottom = function () {
		var m = this.msgs;
		m.scrollTop = m.scrollHeight;
	};

	/** Persist the current conversation (called after each exchange). */
	ChatUI.prototype.persist = function () {
		saveHistory(this.history);
	};

	ChatUI.prototype.send = function (retryText) {
		var self = this;
		if (this.busy) return;

		var text = retryText !== undefined ? retryText : (this.input.value || '').trim();
		if (!text) return;
		if (retryText === undefined) this.input.value = '';

		if (typeof navigator.onLine === 'boolean' && !navigator.onLine) {
			this.updateNetworkUI();
			return;
		}

		this.busy = true;
		this.setSendEnabled(false);
		this.setStatus(this.t('sending', 'Sending\u2026'), 'is-busy');

		this.addMsg('user', text);
		this.history.push({ role: 'user', text: text });
		this.persist();

		// Thinking indicator (three-dot animation via CSS class).
		var thinking = this.addMsg('assistant', '');
		thinking.classList.add('is-thinking');
		var bubble = thinking.querySelector('.wztai-bubble');
		bubble.innerHTML = '<span class="wztai-dot"></span><span class="wztai-dot"></span><span class="wztai-dot"></span>';

		// AbortController: hard timeout so a dead connection never hangs forever.
		var controller = (typeof AbortController !== 'undefined') ? new AbortController() : null;
		var timedOut = false;
		var timer = null;
		if (controller) {
			timer = setTimeout(function () {
				timedOut = true;
				controller.abort();
			}, TIMEOUT_MS);
		}

		var body = {
			message: text,
			session_id: sessionId(),
			history: toApiHistory(this.history.slice(0, -1)) // exclude the message just sent
		};

		function finish() {
			if (timer) clearTimeout(timer);
			self.busy = false;
			self.setSendEnabled(true);
			self.updateNetworkUI();
			self.input.focus();
		}

		function fail(message) {
			thinking.classList.remove('is-thinking');
			bubble.innerHTML = '';
			var errBox = el('div', 'wztai-error');
			errBox.appendChild(el('span', 'wztai-error-text', message));
			var retry = el('button', 'wztai-retry', self.t('retry', 'Retry'));
			retry.type = 'button';
			retry.addEventListener('click', function () {
				// Remove the failed thinking bubble, then resend the same text.
				if (thinking.parentNode) thinking.parentNode.removeChild(thinking);
				// Also drop the last persisted user turn so retry re-sends cleanly.
				if (self.history.length && self.history[self.history.length - 1].role === 'user') {
					self.history.pop();
					self.persist();
				}
				self.send(text);
			});
			errBox.appendChild(retry);
			bubble.appendChild(errBox);
			self.scrollBottom();
		}

		fetch(CFG.restUrl + 'chat', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': CFG.nonce
			},
			body: JSON.stringify(body),
			signal: controller ? controller.signal : undefined
		})
			.then(function (r) {
				if (!r.ok) throw new Error('http_' + r.status);
				return r.json();
			})
			.then(function (data) {
				thinking.classList.remove('is-thinking');
				bubble.innerHTML = '';
				var answer = (data && data.answer) ? data.answer : self.t('error', 'Request failed');
				bubble.textContent = answer;
				if (data && data.sources && data.sources.length) {
					self.addSources(thinking, data.sources);
				}
				self.history.push({ role: 'assistant', text: answer, sources: (data && data.sources) || [] });
				self.persist();
				finish();
			})
			.catch(function (err) {
				var msg;
				if (timedOut) {
					msg = self.t('timeout', 'The server is taking too long to respond. Please try again.');
				} else if (err && err.name === 'AbortError') {
					msg = self.t('timeout', 'The server is taking too long to respond. Please try again.');
				} else if (typeof navigator.onLine === 'boolean' && !navigator.onLine) {
					msg = self.t('offline', 'Network unavailable. Please check your connection.');
				} else {
					msg = self.t('error', 'Request failed, please try again later');
				}
				fail(msg);
				finish();
			});
	};

	ChatUI.prototype.show = function () { this.panel.classList.add('is-open'); this.input.focus(); };
	ChatUI.prototype.hide = function () { this.panel.classList.remove('is-open'); };

	function bootFloating() {
		var root = document.getElementById('wztai-root');
		if (!root || root.dataset.booted) return;
		root.dataset.booted = '1';

		loadConfig().then(function (cfg) {
			var color = root.dataset.color || cfg.color || '#1f6fe5';
			var pos = root.dataset.position || cfg.position || 'right';
			document.documentElement.style.setProperty('--wztai-color', color);
			// Position class on the root so the panel can align with the FAB.
			root.classList.add('wztai-pos-' + pos);

			// FAB
			var fab = el('div', 'wztai-fab wztai-pos-' + pos);
			fab.setAttribute('role', 'button');
			fab.tabIndex = 0;
			fab.setAttribute('aria-label', cfg.botName || 'AI Support');
			// Custom icon from settings; fall back to the default if missing/broken.
			if (cfg.icon) {
				var fabImg = document.createElement('img');
				fabImg.className = 'wztai-fab-img';
				fabImg.alt = '';
				fabImg.draggable = false;
				fabImg.addEventListener('error', function () {
					fab.innerHTML = DEFAULT_FAB_SVG;
				});
				fabImg.src = cfg.icon;
				fab.appendChild(fabImg);
			} else {
				fab.innerHTML = DEFAULT_FAB_SVG;
			}

			var ui = new ChatUI(root, cfg, { inline: false });
			root.appendChild(fab);

			function toggle() {
				if (ui.panel.classList.contains('is-open')) ui.hide();
				else ui.show();
			}
			fab.addEventListener('click', toggle);
			fab.addEventListener('keydown', function (e) {
				if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); toggle(); }
			});
		});
	}

	function bootInline() {
		var nodes = document.querySelectorAll('[data-wztai-inline]');
		if (!nodes.length) return;
		loadConfig().then(function (cfg) {
			nodes.forEach(function (node) {
				if (node.dataset.booted) return;
				node.dataset.booted = '1';
				new ChatUI(node, cfg, { inline: true });
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { bootFloating(); bootInline(); });
	} else {
		bootFloating();
		bootInline();
	}
})();