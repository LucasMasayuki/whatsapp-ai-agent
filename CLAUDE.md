# WhatsApp AI Agent — project notes

Portfolio demo: WhatsApp customer support agent on the official Cloud API (Laravel 13, PHP 8.4, Postgres).

- Tests: local PHP has no SQLite driver; run `docker run --rm -u $(id -u):$(id -g) -v "$PWD":/app -w /app php:8.4-cli php artisan test`.
- Style: `vendor/bin/pint` before finishing.
- Invariants (each has a test, keep them): webhook signature check on raw body; dedupe on unique `messages.wa_message_id`; reply idempotency via unique `in_reply_to_id` stored before sending; statuses only move forward; no free-form reply outside the 24h window or when a human took over.
- Agent: `App\Agent\AgentResponder` (bound when `agent.driver=claude`, i.e. ANTHROPIC_API_KEY set; otherwise `EchoResponder`). Claude calls go only through `App\Agent\LanguageModel`; tests use `Tests\Fakes\FakeLanguageModel`, and `ClaudeLanguageModelTest` stubs the SDK's HTTP transporter.
- Agent invariants: business data only from tools; `look_up_order` scoped to the asking number; system prompt stays stable (no timestamps) for caching; refusal / unavailable model / step limit → hand-off with fallback text.
- Demo business is fictional (Pizzaria Forno Demo); `php artisan demo:order {wa_id}` creates a sample order.
- Demo data only. Never commit real tokens, phone numbers or customer data.
- Panel (`panel/`, Nuxt 4 SPA): presentational components take props and import explicitly (testable with plain Vitest, no Nuxt runtime); pages wire `useApi`/`usePolling`. Validate with `npm test` and `npx eslint .`. Never run vue-tsc / typecheck (it froze the owner's machine).
- Panel API: `/api/admin/*` behind `ADMIN_API_TOKEN` (bearer). Sending an agent message takes over the conversation; all sends go through `OutboundSender`.
- `php artisan demo:conversations --fresh` seeds fictional conversations for screenshots/videos.
- Notifications (phase 4): order status change → `NotifyOrderStatus` (after commit) → `OrderNotifier` → template message (`type=template`, unique `notification_key`) → `SendOutboundMessage`. Invariants: only with `orders.whatsapp_updates`, never to `contacts.opted_out_at`, once per order+event, stale jobs dropped. Template texts in `config/whatsapp_templates.php` must match WhatsApp Manager (docs/whatsapp-templates.md).
- `InboundCommands` runs before the agent: SAIR/VOLTAR and template button payloads (`OPT_OUT`, `FEEDBACK:<order>:<rating>`); a bad rating hands off to a human.
