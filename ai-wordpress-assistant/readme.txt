=== AI WordPress Assistant ===
Contributors: aman-ai
Requires at least: 6.8
Requires PHP: 8.1
Stable tag: 0.2.0

A safety-first AI management assistant with batched scanning, structured AI planning, restore points, verified safe fixes, and rollback.

== Installation ==
Upload the ai-wordpress-assistant directory to wp-content/plugins and activate it. Open AI Assistant in the dashboard.

== AI configuration ==
Choose OpenAI-compatible provider, enter a chat-completions endpoint and API key in Settings. The key is stored server-side and is never returned by REST or JavaScript. AI requests use minimal administrator-provided command context.

== Scanning and Fix All ==
Scan Website batches media, posts and pages in groups of 50. AI Fix Safe Issues creates per-change restore records, applies only the internal allowlist of safe fixes, verifies homepage/database/REST availability, and rolls back on verification failure. AI Fix All follows the same process but does not execute high-risk actions and only includes low-risk fixes when explicitly enabled.

== Privacy ==
Form sharing is disabled by default. No form submissions or full database are sent. Modules can be disabled in Settings.

== Supported integrations ==
Contact Form 7 and WooCommerce are detected when active. Yoast, Rank Math, and All in One SEO detection is available.

== Troubleshooting ==
If verification fails, the session is rolled back and remaining work stops. Check Activity Log, server logs, and hosting loopback access. API requests require a valid endpoint and key.
