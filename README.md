# WhatsApp AI Agent

A production-minded WhatsApp customer support agent built on the official **WhatsApp Cloud API** and **Laravel**.

Customers message a business on WhatsApp; a **Claude** agent answers, looks up data in the business's own system through tools, and hands off to a human when needed.

The demo business is a fictional delivery pizzeria (**Pizzaria Forno Demo**): menu, delivery zones and orders are seeded data.

![Admin panel: a customer handed off by the bot, waiting for a person](docs/screenshots/panel-handoff.png)

> **Status:** all 4 phases done and tested — messaging pipeline, AI agent, admin panel and outbound notifications (see [Roadmap](#roadmap)).

## Why this project

Most WhatsApp bot demos stop at "echo the message back". The hard part of running one for a real business is the plumbing around it:

- Meta delivers webhooks **at least once** — the same message can arrive twice, even concurrently.
- A failed send must be retried **without answering twice**, and without paying the LLM twice.
- Delivery statuses arrive **out of order** (`read` before `delivered`).
- Free-form replies are only allowed within the **24h customer service window**.
- When a human takes over, the bot must **stay quiet**.

This repository handles all of that explicitly, with tests for each case.

## Admin panel

A Nuxt 4 + Vue 3 inbox in [`panel/`](panel) where the team follows every conversation live:

- Conversation list with filters (all / with an agent / bot / closed), search by name or number, and a flag on customers **waiting for a human**.
- Thread with bot and agent messages told apart, WhatsApp delivery ticks (sending, sent, delivered, read, failed with Meta's reason) and `*bold*` rendered safely (no `v-html`).
- **Take over** (pauses the bot), **hand back** to the bot, and **close**. Typing a message also takes over, so the bot and a person never answer at the same time.
- The 24h service window is enforced in the UI and in the API: outside it, free-form messages are blocked with an explanation.
- Last-24h metrics: active conversations, waiting for a human, share resolved by the bot, messages in/out, failed sends.
- Polls every few seconds (paused while the tab is hidden). The selected conversation lives in the URL, so it survives reloads and can be shared.

```bash
cd panel
npm install
npm run dev          # http://localhost:3000 — log in with ADMIN_API_TOKEN from the backend .env
```

![Agent taking over a conversation the bot was handling](docs/screenshots/panel-agent-reply.png)

To have something to look at before connecting WhatsApp:

```bash
docker compose exec app php artisan demo:conversations --fresh
```

## Order notifications (business-initiated)

The pizzeria also messages customers first, with **approved WhatsApp templates** (the only kind of message allowed outside the 24h window):

| Order status | Template | Category |
|---|---|---|
| received | "Recebemos seu pedido FD-1042, previsão 20:30" | utility |
| out for delivery | "Seu pedido FD-1042 saiu para entrega 🛵" | utility |
| delivered (+30 min) | "Chegou bem? 😀 Ótimo · 😐 Ok · 😞 Ruim" | marketing |

- Sent only for orders placed with **"receber atualizações no WhatsApp"** checked, never to a number that opted out, at most **once per order and event**, and dropped if it became stale (no "recebemos seu pedido" after "saiu para entrega").
- **Opt-out:** the "Parar notificações" button or typing *SAIR*; *VOLTAR* turns it back on.
- **Feedback:** the rating is saved on the order; **"😞 Ruim" hands the conversation straight to a person**. Button payloads carry the order code and only count for the number that placed the order.
- These replies are handled by fixed rules, before and instead of the AI agent: deterministic and free.
- A customer replying to a notification reaches the agent with the notification as context.

![A bad rating on the feedback template goes straight to a person](docs/screenshots/panel-feedback-handoff.png)

Templates must be created in WhatsApp Manager first: exact names, texts and buttons are in [docs/whatsapp-templates.md](docs/whatsapp-templates.md).

## What the agent can do

| Customer asks | Tool the agent calls | Data comes from |
|---|---|---|
| "Quais sabores vocês têm?" | `get_menu` | `menu_items` |
| "Entregam na Vila Madalena? Quanto é?" | `check_delivery_fee` | `delivery_zones` (accent/case-insensitive match) |
| "Cadê meu pedido?" | `look_up_order` | `orders` — **only orders from the same WhatsApp number** |
| "Vocês estão abertos?" | `check_opening_hours` | business hours + current time in São Paulo |
| "Quero falar com uma pessoa" / complaint / refund | `hand_off_to_human` | pauses the bot for that conversation |

The model only *asks* for a tool; Laravel validates the input, runs the query and decides what comes back. Prices, fees, ETAs and order status always come from the database, never from the model.

### Guardrails

- **Bounded cost:** last 20 messages of history, at most 5 tool steps per reply, a daily reply cap per conversation, `low` effort for chat. The system prompt and tool definitions are cached (prompt caching), so follow-up turns pay a fraction for them.
- **Debounce:** a customer who sends "oi" + "tem margherita?" + "entrega na lapa?" gets one answer to all three.
- **Fails safe:** if the model refuses, the API key is invalid, a tool throws, or the step limit is hit, the customer gets a polite message and the conversation goes to a human. Rate limits and server errors are retried by the queue instead.
- **Never answers twice:** the reply text is stored before sending, so a retry resends the same text without calling the model again.
- **Prompt injection:** instructions inside customer messages can't change the rules, and tools can only read the asking customer's own orders.

## Architecture

```
WhatsApp ──► POST /api/webhooks/whatsapp
               │  verify X-Hub-Signature-256 (HMAC, constant-time)
               │  200 immediately, no business logic in the request
               ▼
         ProcessWhatsAppWebhook (queue)
               │  parse entry[].changes[].value
               ├─ messages ─► InboundMessageRecorder
               │                 dedupe on unique wa_message_id
               │                 contact + open conversation + message
               │                 └─► ReplyToConversation (queue)
               │                       skip if human took over / outside 24h window
               │                       store reply as "pending" (unique in_reply_to_id)
               │                       AgentResponder: Claude + tools (loop, limits, fallbacks)
               │                       send via Graph API, retry 429/5xx, fail fast on other 4xx
               │
               └─ statuses ─► StatusRecorder
                                 sent → delivered → read, never backwards; failed stores Meta's error
```

Key files:

| Path | What it does |
|---|---|
| `app/Http/Middleware/VerifyWhatsAppSignature.php` | Rejects webhooks not signed by Meta |
| `app/WhatsApp/WebhookPayload.php` | Parses Meta's nested payload into typed messages and statuses |
| `app/WhatsApp/WhatsAppClient.php` | Graph API client (send text, mark as read) |
| `app/Conversations/InboundMessageRecorder.php` | Exactly-once persistence of inbound messages |
| `app/Jobs/ReplyToConversation.php` | Idempotent reply: never sends twice, never asks the responder twice |
| `app/Agent/AgentResponder.php` | The agent loop: tools, limits, fallbacks, hand-off |
| `app/Agent/ClaudeLanguageModel.php` | Claude via the official Anthropic PHP SDK |
| `app/Agent/Tools/` | The five tools the agent can call |
| `app/Agent/ConversationHistory.php` | Stored WhatsApp messages → model turns (merged, bounded) |
| `app/Agent/SystemPrompt.php` | Business rules and FAQ, kept stable for prompt caching |
| `app/Http/Controllers/Admin/` | Panel API: conversations, take over / hand back / close, agent messages, metrics |
| `app/Conversations/OutboundSender.php` | One idempotent send path for bot replies, agent messages and templates |
| `app/Outbound/OrderNotifier.php` | Decides whether an order notification may go out, and queues it once |
| `app/Outbound/TemplateCatalog.php` | Template payloads (body params, per-order button payloads) and readable previews |
| `app/Conversations/InboundCommands.php` | Opt-out / opt-in and template button taps, before the agent |
| `config/whatsapp_templates.php` | Templates, status → template mapping, opt-out keywords |
| `panel/app/pages/index.vue` | The inbox: list, thread, actions, polling |
| `panel/app/components/` | Presentational components (list, bubble, header, composer, metrics) |
| `app/Enums/MessageStatus.php` | Forward-only delivery status machine |

## Running locally

Requirements: Docker, and a Meta developer account (free).

```bash
cp .env.example .env
docker compose up --build        # app on :8000, queue worker, Postgres
docker compose exec app php artisan key:generate
```

### Connect a WhatsApp test number

1. Create an app at [developers.facebook.com](https://developers.facebook.com) and add the **WhatsApp** product. Meta gives you a free test number that can message up to 5 verified recipients.
2. In **WhatsApp > API Setup**, copy the **Phone number ID** and a token into `.env` (`WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_ACCESS_TOKEN`). For anything beyond a quick test, use a System User token.
3. Copy the **App secret** (App settings > Basic) into `WHATSAPP_APP_SECRET`.
4. Expose the app: `ngrok http 8000`.
5. In **WhatsApp > Configuration**, set the callback URL to `https://<your-ngrok>/api/webhooks/whatsapp`, the verify token to your `WHATSAPP_VERIFY_TOKEN`, and subscribe to the `messages` field.
6. Send a message from your phone to the test number.

### Turn on the AI agent

Set `ANTHROPIC_API_KEY` in `.env` and restart (`docker compose up -d`). Without a key the bot runs in echo mode, which is enough to test the WhatsApp side.

Create a fictional order for your own number so the agent has something to find:

```bash
docker compose exec app php artisan demo:order 5511999990000 --status=out_for_delivery
```

Then ask the bot on WhatsApp: *"cadê meu pedido?"*, *"entregam em Pinheiros?"*, *"quais pizzas vocês têm?"*, *"quero falar com um atendente"*.

Move the order along to receive the notification templates (once they are approved in WhatsApp Manager):

```bash
docker compose exec app php artisan demo:order-status FD-1234 out_for_delivery
docker compose exec app php artisan demo:order-status FD-1234 delivered
```

The default model is `claude-opus-5-5`. For a cheaper public demo you can set `ANTHROPIC_MODEL=claude-haiku-5-5` and `ANTHROPIC_REFUSAL_FALLBACK=false` (Haiku has no server-side refusal fallback).

## Tests

```bash
php artisan test        # or: docker compose exec app php artisan test
vendor/bin/pint --test  # code style

cd panel && npm test    # Vitest: formatting helpers and components
npm run lint            # ESLint
```

The suite covers notifications (template payloads, opt-in/opt-out, once per event, stale drops, rejected templates, feedback and escalation, forged payloads), the WhatsApp side (signature validation, handshake, duplicate webhooks, retries after Meta 5xx, non-retryable errors, human takeover, out-of-order statuses, payload parsing) and the agent (tool loop, parallel tool calls, hand-off, refusal, unavailable model, step and daily limits, debounce, history building, each tool's queries, and the real Anthropic SDK with its HTTP layer stubbed to check the exact request sent). On the panel side, Vitest covers the formatting helpers and each component's behavior (delivery states, composer rules, take-over/hand-back buttons, XSS-safe rendering). No API key or network needed. CI runs backend and panel on every push.

## Roadmap

- [x] **Phase 1 — Messaging pipeline:** signed webhook, queue, dedupe, idempotent replies, delivery statuses
- [x] **Phase 2 — AI agent:** Claude with tool calling (menu, delivery fee, order status, opening hours, hand-off), FAQ in a cached system prompt, debounce, cost limits, safe fallbacks
- [x] **Phase 3 — Admin panel (Vue 3 + Nuxt):** live conversations, take over / hand back / close, agent messages, metrics
- [x] **Phase 4 — Outbound notifications:** approved templates on order status changes, feedback with automatic escalation, opt-out / opt-in

## Stack

PHP 8.4 · Laravel 13 · Nuxt 4 · Vue 3 · Tailwind CSS 4 · PostgreSQL · Laravel queues · WhatsApp Cloud API · Claude (Anthropic PHP SDK) · PHPUnit · Vitest · Pint · ESLint · GitHub Actions · Docker

## License

MIT
