=== ForgeHub Blog Related Products AI ===
Contributors: wpforgehub
Tags: related products, woocommerce, ai, blog, recommendations
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect blog posts with relevant WooCommerce products via manual assignment, BYOK AI matching, or keyword fallback with conditional display.

== Description ==

Turn your content marketing into revenue without cluttering unrelated articles. **ForgeHub Blog Related Products AI** links your blog posts to your WooCommerce products using three smart layers:

1. **Manual Product Assignment (Highest Priority):** Pin specific products to any blog post from the post editor meta box with live search and drag-free ordering. Manual picks are never overwritten by AI.
2. **BYOK AI Product Matching:** Analyze any post against your WooCommerce catalog using your own OpenAI, Google Gemini, Anthropic Claude, DeepSeek, OpenRouter, or custom OpenAI-compatible API key (Ollama, Groq, vLLM). Zero server bloat and zero middleman fees.
3. **Smart Keyword & Category Fallback:** Optionally match products locally by shared keywords, categories, and tags when no manual or AI match exists.

**Conditional Display ("Only Show When Matched"):** If a blog post has no genuinely relevant products, the widget renders nothing at all — keeping your sidebar and article layout clean.

### Key Features (Free Version)
* **Post Editor Meta Box:** Per-post display mode (Auto / Manual Only / Hide), custom heading override, manual product picker, and single-post BYOK AI matcher.
* **6 BYOK AI Providers + Custom Model ID:** Gemini, OpenAI, Claude, DeepSeek, OpenRouter, and Custom OpenAI-compatible endpoints with free-text model ID override.
* **Flexible Display:** `[forgehub_related_products]` shortcode, Gutenberg dynamic block, classic widget, and optional auto-append below post content.
* **Customizable High-Contrast Design:** Sidebar list, compact list, or card grid layouts; Dark, Light, or Auto themes; custom accent color and element toggles (WCAG 2.1 AA).
* **Zero Server Overhead:** Runs directly from your site using native HTTP requests and lightweight transient caching.

### Pro Features (Separate Commercial Plugin)
Need store-wide automation and click insights? The separate commercial Pro edition is available at [WPForgeHub](https://wpforgehub.com/product/blog-related-products-ai/) and is not bundled in this free plugin:
* **Bulk AI Matcher:** Scan and match all published blog posts in batches with overwrite protection.
* **Auto-Match on Publish:** Automatically match products when new articles go live.
* **Click Tracking Analytics:** Measure which blog-to-product recommendations drive the most clicks.

== Installation ==

1. Upload the `forgehub-blog-related-products-ai` folder to `/wp-content/plugins/`.
2. Activate the plugin through the **Plugins** menu.
3. Navigate to **Settings > Related Products AI** to configure your design, fallback rules, and optional BYOK AI key.
4. Add the `[forgehub_related_products]` shortcode, Gutenberg block, or widget to your blog sidebar.

== Frequently Asked Questions ==

= What happens if a blog post has no related products? =
The plugin outputs nothing at all, so no empty box or awkward placeholder appears in your sidebar or post layout.

= Do I need an AI API key to use this plugin? =
No. Manual product assignment and local keyword/category fallback work completely offline without any API key. AI matching is optional and uses your own API key (BYOK).

= Will AI matching overwrite my manually selected products? =
Never. Manual assignments always take top priority and are strictly protected from AI overwrites.

= Does this require WooCommerce? =
Yes, WooCommerce must be active so the plugin can read and display your published products.

== Changelog ==

= 1.0.0 =
* Initial release: manual product picker meta box, single-post BYOK AI matching (6 providers + custom model ID), local keyword/category fallback, conditional display, customizable sidebar/compact/cards layouts, `[forgehub_related_products]` shortcode, Gutenberg block, and widget.
