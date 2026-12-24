=== Hi360x AI Sales Agent for WooCommerce ===
Contributors: 360techusa
Tags: ai chat, sales agent, woocommerce, live chat, chatbot
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Add a Hi360x AI sales agent to your store: it answers from your real catalog and stock, builds the cart, and sends shoppers to checkout.

== Description ==

Hi360x AI Sales Agent connects your WooCommerce store to a Hi360x AI agent that sells while you sleep — in your customers' language.

Unlike a generic chatbot that only answers FAQs, your Hi360x agent can:

* **Answer from your real catalog** — product names, exact prices, stock availability and product links, read live from WooCommerce.
* **Build the cart for the shopper** — the agent creates a ready-to-pay checkout with the exact products and quantities the customer asked for.
* **Check order status** — with order number + billing email verification.
* **Sell in Spanish, English and more** — the agent replies in the customer's language, message by message.
* **Stay out of the way at checkout** — hide the widget on checkout, cart or My Account pages.

The agent itself (personality, knowledge, channels such as WhatsApp, Instagram, Messenger and voice, and tools) is configured in Hi360x. This plugin installs the chat widget on your store and exposes a secure transactional API that only your agent can call, protected by a secret key generated in the plugin settings.

**Requirements**

* A Hi360x account with a text agent and an active Chat Widget (paid Hi360x service; free trial available at https://hi360x.us).
* WooCommerce (required plugin dependency) for the transactional features (catalog, cart, orders).
* Your store URL added to the widget's Allowed origins in Hi360x.

**External service disclosure**

This plugin connects your site to the Hi360x service (api.hi360x.us), operated by 360 Technologies USA LLC:

* When the widget is enabled, your storefront loads the official Hi360x widget script from https://api.hi360x.us/javascripts/widget-embed.js so visitors can chat with your agent. Chat messages visitors send are processed by Hi360x to generate agent replies.
* The transactional API endpoints in this plugin are called by your Hi360x agent (authenticated with your secret key) to read catalog/stock data, create cart links and check order status. No data is sent to Hi360x until you configure and enable the plugin and the agent tool.
* Hi360x Terms: https://hi360x.us/terms/ — Privacy Policy: https://hi360x.us/privacy/

== Installation ==

1. Install and activate the plugin (Plugins > Add New, search "Hi360x", or upload the ZIP).
2. In Hi360x, create a text agent for your store and a Chat Widget for it. Add your store URL (exact, with https, no trailing slash) to the widget's Allowed origins, and create an active access token.
3. In WordPress go to Settings > Hi360x Agent. Paste the Widget ID and token from the widget's Integration snippet (or paste the whole snippet), enable the widget, and save. Saving generates your transactional API key.
4. In Hi360x, open your agent's Tools tab and add the http_request tool pointing to your store's agent endpoint (shown in the plugin settings), with your API key in the headers. The step-by-step manual with copy-paste instructions is at https://hi360x.us.
5. Open your store in a private window and test: ask a price, ask about stock, and ask the agent to add products to the cart.

== Frequently Asked Questions ==

= Does the agent really add products to the cart? =

Yes. When a shopper asks to buy, the agent calls this plugin's secure API, which creates a single-use checkout link (valid 30 minutes) with the exact products and quantities. The shopper lands on your normal WooCommerce checkout with the cart already built. Payment always happens in your checkout — the agent never asks for card details in chat.

= What does the agent know about my store? =

Only what the API returns when it asks: published products, prices, stock and permalinks, plus order status when the customer provides order number and billing email. The API requires your secret key; keep it private and rotate it if it leaks.

= Why doesn't the widget appear? =

Check that the widget is Active in Hi360x, the token is not revoked, Allowed origins contains your exact store URL with https, and the plugin is enabled with Widget ID and token saved. Also check the visibility options (hidden on checkout by default).

= Does this plugin collect data by itself? =

No. The plugin stores only its settings. Visitor chat is processed by the Hi360x service as described in the external service disclosure above.

= Is a Hi360x account required? =

Yes. The plugin is the connector; the AI agent runs on Hi360x (paid service with free trial). Without a Hi360x widget ID and token, the plugin does nothing.

== Changelog ==

= 0.3.4 =
* Full internationalization: English source strings with bundled Spanish translation (es_ES, es_MX, es_US) in /languages.
* Transactional API error messages are now translatable.


= 0.3.3 =
* Added the Requires Plugins: woocommerce header so WordPress enforces the WooCommerce dependency.
* Hardened settings handling: explicit manage_options capability on the registered setting and a capability check in the sanitize callback (the settings form already posts to options.php with a settings_fields nonce).
* Cart-link handler now only accepts the exact single-use token format it generates (32 hex characters, 30-minute transient, deleted on open).

= 0.3.2 =
* Pre-submission fixes: settings links, unified agent endpoint shown in settings, API key regeneration, script loaded via wp_enqueue_script.

= 0.3.1 =
* Unified agent endpoint (catalog + cart + order status in one tool), free-shipping preselection at checkout.

= 0.3.0 =
* Transactional API: live catalog/stock, agent-built cart links, order status, secret-key authentication.

= 0.2.0 =
* Structured Widget ID + token fields with the official Hi360x widget script; snippet auto-extraction; placeholder token rejection.

= 0.1.0 =
* Initial release: settings page, official snippet, WooCommerce visibility rules.
