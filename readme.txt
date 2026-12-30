=== WZT AI Support ===
Contributors: kelerkgibo
Tags: ai chatbot, customer support, rag, knowledge base, woocommerce
Requires at least: 6.0
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.4.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Grounded AI customer-support chatbot with a local RAG knowledge base. Answers visitors strictly from your own content - never makes things up.

== Description ==

WZT AI Support turns your WordPress site into an AI customer-support desk. It builds a vector knowledge base (RAG) from your published content and any documents you feed it, then answers visitors **only** from that data.

**How it works**

1. Install and activate the plugin.
2. (Optional) Feed it your product documents: paste FAQs or upload TXT / Markdown / DOCX / PDF.
3. Click "Start indexing" to chunk and vectorize your posts, pages (and WooCommerce products, if enabled).
4. A floating support chat appears on your site (or use the `[wztai_chatbot]` shortcode for an inline chat).

Visitors ask questions in natural language. The bot retrieves the most relevant chunks (hybrid vector + full-text search) and answers strictly from them. If the knowledge base has no answer, it says so instead of inventing one ("grounded-only" mode) and can show your contact details.

**Two AI modes**

* **Offline mode (default)** - built-in retrieval engine with hashing embeddings and extractive answers. No API keys, no external services, zero cost. Ideal for testing and for sites that want everything self-hosted.
* **API mode** - connect any OpenAI-compatible endpoint (local gateways like Ollama/LM Studio/vLLM, OpenAI, DeepSeek, etc.) for real embeddings and fluent LLM answers. Your API key stays on your server.

**Features**

* Vector knowledge base stored in your own MySQL database (no external vector DB required).
* Auto-indexing of posts, pages and WooCommerce products (title, descriptions, attributes, price); updated content is re-indexed automatically.
* Manual documents with retrieval priority: pasted text/FAQ or uploaded files.
* Grounded-only answering with source links; anti-hallucination by design.
* Floating chat widget (position/color/name/welcome/custom icon configurable) + `[wztai_chatbot]` shortcode.
* Custom floating button icon: upload your own logo (PNG/JPG/WebP/GIF/SVG, recommended 256×256 square) from Settings.
* Real-time chat feedback: request timeout detection, one-click retry, offline banner, and conversation persistence across page refresh.
* Rate limiting, conversation logs with retention policy, IP stored as hash only.
* Bilingual UI (English / 简体中文), i18n-ready.

**Privacy**

In offline mode nothing leaves your server. In API mode, the question and the retrieved excerpts are sent to the AI endpoint you configure. Conversation logs are optional and can be disabled; visitor IPs are never stored in plain text.

**About**

WZT AI Support is developed and maintained by 沃之涛科技 (Wozhitao Technology), a WordPress studio offering website development, SEO, maintenance and custom development: https://www.seoceo.cn

== Installation ==

1. Upload the `wzt-ai-support` folder to `/wp-content/plugins/` (or install the ZIP via the Plugins menu).
2. Activate the plugin through the "Plugins" menu.
3. Open "WZT AI 客服" in the admin sidebar.
4. (Optional) Upload product documents on the Knowledge Base page.
5. Click "Start indexing" to build the knowledge base from your site content.
6. Configure the widget and behavior under "设置" (Settings).

== Frequently Asked Questions ==

= Does it need an OpenAI account? =

No. Offline mode works entirely on your server. API mode is optional and works with any OpenAI-compatible endpoint.

= Will it invent answers? =

No. With strict grounded mode (default on), if the retrieved knowledge base has no relevant answer, the bot explicitly says it does not know and can point visitors to your contact details.

= Does it work with WooCommerce? =

Yes. Enable "WooCommerce products" in settings and products (name, descriptions, attributes, price) are indexed alongside your content.

= Where is the data stored? =

Everything lives in your own MySQL database (three `wztai_*` tables) and, for uploaded files, your uploads directory. Uninstalling keeps the data unless you enable "purge on uninstall".

== Screenshots ==

1. Floating chat widget answering strictly from your knowledge base, with source links.
2. Knowledge Base page: batch document upload (multi-select / drag & drop) and one-click site indexing.
3. Settings: widget appearance, custom floating button icon, grounded mode and rate limit.
4. Chat logs with hit / miss tracking to find knowledge-base gaps.

== Changelog ==

= 0.4.0 =
* Added a company/service footer on admin pages (Wozhitao Technology: WordPress development, SEO, maintenance, customization - www.seoceo.cn).
* Author link updated to www.seoceo.cn; plugin fully open source under GPL-2.0-or-later.

= 0.3.1 =
* Batch document uploads on the Knowledge Base page: multi-select and drag & drop, per-file progress and results.
* Fixed the admin "Start indexing" AJAX nonce field name (was silently failing).

= 0.3.0 =
* Custom floating button icon: upload your own logo (PNG / JPG / WebP / GIF / SVG, recommended 256×256 square, max 2MB) from Settings; graceful fallback to the default icon.

= 0.2.0 =
* Admin & widget UI redesign (cards, badges, gradient FAB, dark mode). Real-time chat feedback: 30s timeout detection, failed-message retry, offline banner, conversation persistence across page refresh. Fixed admin assets never loading (wrong hook suffixes) and widget panel positioning.

= 0.1.0 =
* Initial release: RAG knowledge base (posts/pages/products/manual documents), hybrid vector + full-text retrieval, offline and OpenAI-compatible API modes, grounded-only chat, floating widget + shortcode, admin pages (knowledge base, settings, logs), rate limiting and log retention.