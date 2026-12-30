=== WZT AI Support ===
Contributors: kelerkgibo
Tags: ai, chatbot, customer-support, knowledge-base, woocommerce
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Grounded AI support chatbot: build a local knowledge base from your own content and answer visitors strictly from it. Offline-ready, zero-cost.

== Description ==

有依据（Grounded）的 AI 客服机器人：用你自己的内容构建本地知识库，只按资料回答访客，绝不编造。离线可用、零成本，可选接入大模型 API。

WZT AI Support 把你的 WordPress 网站变成 AI 客服台。它从你发布的内容和你投喂的文档构建向量知识库（RAG），然后**只按这些数据**回答访客。

**工作原理**

1. 安装并启用插件。
2. （可选）投喂产品资料：粘贴 FAQ，或上传 TXT / Markdown / DOCX / PDF。
3. 点击「开始索引」，将文章、页面（以及启用后的 WooCommerce 产品）切块并向量化。
4. 网站前台出现悬浮客服聊天窗（也可用 `[wztai_chatbot]` shortcode 内嵌到任意页面）。

访客用自然语言提问，机器人用混合检索（向量 + 全文）找出最相关的段落，只按这些段落回答。知识库里没有答案时，它会如实说不知道，而不是编造（"有依据回答"模式），并可以展示你配置的联系方式。

**两种 AI 模式**

* **离线模式（默认）**——内置检索引擎（哈希嵌入 + 抽取式回答），无需 API key、不调用外部服务、零成本。适合先用起来，以及要求数据全部留在自己服务器的网站。
* **API 模式**——接入任意 OpenAI 兼容接口（Ollama / LM Studio / vLLM 等本地网关、OpenAI、DeepSeek 等），获得真实嵌入向量与更流畅的大模型回答。API key 只保存在你自己服务器上。

**功能特性**

* 向量知识库存你自己的 MySQL 数据库（无需外部向量数据库）。
* 文章、页面、WooCommerce 产品（名称、描述、属性、价格）自动索引；内容更新自动重新索引。
* 手动资料带检索优先权：粘贴文本/FAQ 或上传文件。
* 有依据回答 + 来源链接，从设计上防幻觉。
* 悬浮聊天窗（位置/颜色/客服名称/欢迎语/自定义图标均可配置）+ `[wztai_chatbot]` shortcode。
* 自定义悬浮按钮图标：后台上传自己的 logo（PNG/JPG/WebP/GIF/SVG，建议 256×256 正方形）。
* 实时聊天反馈：请求超时检测、一键重试、离线提示横幅、刷新页面不丢对话。
* 访问限流、对话日志与保留策略，访客 IP 仅存哈希。
* 界面中英双语（English / 简体中文），i18n-ready。

**隐私**

离线模式下没有任何数据离开你的服务器。API 模式下，问题与检索到的段落会发送给你配置的 AI 接口。对话日志可关闭；访客 IP 绝不以明文存储。

插件每日发送一次**匿名使用统计**到开发者服务器（auth.seoceo.cn），内容仅包含：插件版本、WordPress/PHP 版本、站点语言、是否启用 WooCommerce、知识库资料数、累计对话数，以及由站点地址哈希生成的匿名站点标识（不上传域名本身）。绝不包含访客提问、回答、IP 或任何个人信息，仅用于产品统计。可在「设置 → 使用统计（匿名）」一键关闭。

**关于作者**

WZT AI Support 由沃之涛科技（Wozhitao Technology）开发维护——一家提供 WordPress 建站、SEO 优化、网站维护与定制开发的工作室：https://www.seoceo.cn

---

**English summary**

WZT AI Support turns your WordPress site into an AI customer-support desk. It builds a vector knowledge base (RAG) from your published content and any documents you feed it, then answers visitors **only** from that data — grounded-only, anti-hallucination by design.

* **Offline mode (default)**: built-in retrieval engine, no API keys, zero cost, nothing leaves your server.
* **API mode**: connect any OpenAI-compatible endpoint (Ollama / LM Studio / vLLM, OpenAI, DeepSeek, etc.); your key stays on your server.
* Auto-indexing of posts, pages and WooCommerce products; manual documents with retrieval priority; floating widget + `[wztai_chatbot]` shortcode; custom icon; rate limiting; conversation logs; bilingual UI (English / 简体中文).
* Developed by 沃之涛科技 (Wozhitao Technology) — WordPress development, SEO, maintenance & custom development: https://www.seoceo.cn

== Installation ==

**中文**

1. 将 `wzt-ai-support` 文件夹上传到 `/wp-content/plugins/`（或在「插件 → 安装插件」直接上传 ZIP）。
2. 在「插件」菜单启用插件。
3. 打开后台侧边栏「WZT AI 客服」。
4. （可选）在知识库页上传产品资料（支持多选与拖拽批量上传）。
5. 点击「开始索引」构建知识库。
6. 在「设置」中配置客服窗口样式、悬浮按钮图标与行为。

**English**

1. Upload the `wzt-ai-support` folder to `/wp-content/plugins/` (or install the ZIP via the Plugins menu).
2. Activate the plugin through the "Plugins" menu.
3. Open "WZT AI 客服" in the admin sidebar, feed optional documents, click "Start indexing", then configure the widget under Settings.

== Frequently Asked Questions ==

= 需要 OpenAI 账号吗？(Does it need an OpenAI account?) =

不需要。离线模式完全在你自己服务器上运行。API 模式可选，兼容任意 OpenAI 接口（含 DeepSeek 等境内模型）。

= 会不会编造答案？(Will it invent answers?) =

不会。严格的有依据模式（默认开启）下，知识库没有相关答案时，机器人会明确说不知道，并可以引导访客查看你配置的联系方式。

= 支持 WooCommerce 吗？=

支持。在设置中启用「WooCommerce 产品」后，产品（名称、描述、属性、价格）会与文章内容一起被索引。

= 数据存在哪里？(Where is the data stored?) =

全部在你自己的 MySQL 数据库（三张 `wztai_*` 表）和 uploads 目录（上传的文件）。卸载时默认保留数据，除非开启"卸载即清除"。

== Screenshots ==

1. 悬浮客服聊天窗：只按知识库回答，附来源链接。
2. 知识库页：批量上传资料（多选/拖拽）与一键全站索引。
3. 设置页：客服窗口样式、自定义悬浮按钮图标、有依据模式与限流。
4. 对话日志：命中/未命中统计，帮你发现知识库缺口。

== Changelog ==

= 1.0.0 =
* 首个提交至 wordpress.org 官方插件目录的正式版本：功能完整、中英双语、离线可用、零成本。
* 包含 0.5.0 的匿名使用统计（完整披露、可一键关闭）与中文全文检索修复。

= 0.5.0 =
* 新增匿名使用统计（每日一次，默认开启、设置页可一键关闭）：仅上报版本/环境/聚合计数与哈希站点标识，不含任何访客数据与域名，用于开发者了解插件使用情况。
* 新增独立的对话计数（不受「对话日志」开关影响），统计更准确。
* 修复中文全文检索：FULLTEXT 查询由 BOOLEAN MODE 改为自然语言模式，配合 ngram 解析器，中文问句现在能正确命中知识库（此前中文提问常返回"未找到答案"）。

= 0.4.0 =
* 后台页面底部新增公司服务卡片（沃之涛科技：WordPress 建站 / SEO 优化 / 网站维护 / 定制开发，www.seoceo.cn）。
* 作者链接更新为 www.seoceo.cn；插件完全开源（GPL-2.0-or-later）。
* 仓库描述改为中英双语（中文为主）。

= 0.3.1 =
* 知识库页批量上传资料：多选 + 拖拽，逐文件进度与结果。
* 修复后台「开始索引」AJAX nonce 字段名（此前静默失败）。

= 0.3.0 =
* 自定义悬浮按钮图标：后台上传自己的 logo（PNG/JPG/WebP/GIF/SVG，建议 256×256 正方形，≤2MB），加载失败自动回退默认图标。

= 0.2.0 =
* 后台与聊天窗 UI 全面改版（卡片、徽章、渐变悬浮按钮、暗色模式）。实时反馈：30 秒超时检测、失败重试、离线横幅、刷新页面不丢对话。修复后台样式脚本未加载与聊天面板定位问题。

= 0.1.0 =
* 首个版本：RAG 知识库（文章/页面/产品/手动资料）、向量+全文混合检索、离线与 OpenAI 兼容 API 两种模式、有依据聊天、悬浮窗 + shortcode、后台管理三页、限流与日志保留。