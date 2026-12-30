# WZT AI Support – AI智能客服知识库

Grounded AI customer-support chatbot for WordPress. It builds a local RAG knowledge base from your posts, pages, WooCommerce products and uploaded product documents, then answers visitors **strictly from that data — never making things up**.

中文简介：基于 WordPress 的"防幻觉"AI 客服插件。用你自己的文章、商品页和上传的产品资料构建本地向量知识库（RAG），机器人只按这些资料回答，资料里没有就明确拒答并引导联系你。默认离线模式零成本运行，数据全部留在你自己的服务器。

[![License: GPL v2 or later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue.svg)](https://www.gnu.org/licenses/gpl-2.0.html)

## Why "grounded"?

Most AI chatbots hallucinate. For product / industrial / B2B sites a wrong answer (voltage, size, compatibility) is a real business loss. WZT AI Support only answers from your own content:

- Hybrid retrieval (vector similarity + MySQL FULLTEXT) over your knowledge base
- Strict mode: if nothing relevant is found, the bot says so and shows your contact details
- Source links shown with every answer

## Features

- **Offline mode (default)** — built-in retrieval engine, no API keys, zero cost, nothing leaves your server
- **API mode (optional)** — any OpenAI-compatible endpoint (OpenAI, DeepSeek, Ollama, vLLM…); your key stays on your server
- Vector knowledge base in your own MySQL (no external vector DB required)
- Auto-index posts / pages / WooCommerce products; manual documents (TXT / Markdown / DOCX / PDF) with retrieval priority
- Floating chat widget (position, color, name, welcome message, custom icon) + `[wztai_chatbot]` shortcode
- Real-time chat UX: 30s timeout detection, one-click retry, offline banner, conversation persistence across page refresh
- Batch document upload with multi-select and drag & drop
- Rate limiting, chat logs with retention policy, visitor IPs stored as hash only
- Bilingual admin & widget (English / 简体中文)

## Requirements

- WordPress 6.0+
- PHP 7.4+
- MySQL 5.7+ / MariaDB 10.3+ (FULLTEXT with ngram parser recommended)

## Installation

1. Upload the `wzt-ai-support` folder to `/wp-content/plugins/` (or install the ZIP via Plugins → Add New → Upload).
2. Activate the plugin through the Plugins menu.
3. Open **WZT AI 客服** in the admin sidebar, feed documents (optional) and click **Start indexing**.
4. Configure the widget under **设置** (Settings).

## Usage

- Inline chat anywhere: shortcode `[wztai_chatbot]`
- Knowledge base: Knowledge Base page → add documents → start indexing
- Settings: widget appearance, indexing scope, grounded mode, rate limit, log retention

## Privacy

In offline mode nothing leaves your server. In API mode, the question and retrieved excerpts are sent to the AI endpoint you configure. Conversation logs are optional; visitor IPs are never stored in plain text.

The plugin sends one **anonymous usage report** per day to the developer's server (auth.seoceo.cn): plugin/WP/PHP versions, site language, WooCommerce flag, knowledge-base document count, total chat count, and a site ID hashed from your site URL (the domain itself is never uploaded). No visitor content, no personal data. Disable it anytime under Settings → Usage statistics (anonymous). 插件每日发送一次匿名使用统计（仅版本/环境/聚合计数与哈希站点标识，不含访客数据与域名），可在设置页一键关闭。

## About / 关于

Developed and maintained by **郑州沃之涛科技有限公司 (Wozhitao Technology)** — a professional WordPress team offering website development, SEO optimization, site maintenance and custom development.

郑州沃之涛科技有限公司专业提供：WordPress 建站 · SEO 优化 · 网站维护 · 定制开发。版本持续更新，欢迎 Issue / PR。

- 官网：https://www.seoceo.cn
- 官网：https://www.rbzzz.com

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).