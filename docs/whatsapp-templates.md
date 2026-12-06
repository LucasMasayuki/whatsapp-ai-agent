# WhatsApp templates

Messages the business sends first (order updates, feedback requests) must use a **template approved by Meta**. Free-form text is only allowed within 24h of the customer's last message.

The app references templates by name; the text itself lives in Meta. Create each one in **WhatsApp Manager → Message templates → Create template**, with exactly the name, language, category, body and buttons below. They mirror `config/whatsapp_templates.php`.

Approval usually takes from minutes to a day. Until a template is approved, sending it fails with Meta error `132001`, and the panel shows the message as failed with that reason.

---

## `pedido_confirmado`

- **Category:** Utility
- **Language:** Portuguese (BR) — `pt_BR`
- **Body:**

  ```
  Oi, {{1}}! Recebemos seu pedido *{{2}}*. A previsão de entrega é às {{3}}. Avisamos por aqui quando ele sair para entrega.
  ```

  Sample values (Meta asks for them): `Maria`, `FD-1042`, `20:30`
- **Buttons:** Quick reply → `Parar notificações`

## `pedido_saiu_para_entrega`

- **Category:** Utility
- **Language:** `pt_BR`
- **Body:**

  ```
  {{1}}, seu pedido *{{2}}* saiu para entrega e deve chegar por volta das {{3}}. 🛵
  ```

  Sample values: `Maria`, `FD-1042`, `20:30`
- **Buttons:** Quick reply → `Parar notificações`

## `avaliacao_pedido`

- **Category:** Marketing (a feedback request is not about completing the transaction, so Meta classifies it as marketing)
- **Language:** `pt_BR`
- **Body:**

  ```
  Oi, {{1}}! Seu pedido *{{2}}* chegou bem? Conta pra gente como foi:
  ```

  Sample values: `Maria`, `FD-1042`
- **Buttons:** Quick replies → `😀 Ótimo`, `😐 Ok`, `😞 Ruim`

---

## How buttons are wired

Quick-reply **payloads** are set per message when sending (not in WhatsApp Manager), so a tap tells the app which order it was about:

| Button | Payload sent | What the app does |
|---|---|---|
| Parar notificações | `OPT_OUT` | Marks the number as opted out; no more templates are sent to it |
| 😀 Ótimo / 😐 Ok | `FEEDBACK:<order>:good` / `:ok` | Saves the rating on the order and thanks the customer |
| 😞 Ruim | `FEEDBACK:<order>:bad` | Saves the rating and **hands the conversation to a person** |

The customer can also type **SAIR** to stop notifications and **VOLTAR** to turn them back on. These replies are handled by fixed rules, before and instead of the AI agent.

## Rules the app enforces

- A template is only sent for orders placed with **"receber atualizações no WhatsApp"** checked (`orders.whatsapp_updates`).
- Never to a number that opted out.
- At most once per order and event, even if the status is saved twice or a job is retried.
- The feedback request goes out `WHATSAPP_FEEDBACK_DELAY_MINUTES` after delivery (default 30), and is dropped if the order changed status meanwhile.
- A rating only counts for an order placed by the same WhatsApp number that tapped the button.
- A notification that became stale before it was sent is dropped: if the order is already out for delivery when the "pedido confirmado" job runs, the customer never gets "recebemos seu pedido" after "saiu para entrega".

## Trying it locally

```bash
docker compose exec app php artisan demo:order 5511999990000 --name="Seu Nome"          # sends pedido_confirmado
docker compose exec app php artisan demo:order-status FD-1234 out_for_delivery         # sends pedido_saiu_para_entrega
docker compose exec app php artisan demo:order-status FD-1234 delivered                # sends avaliacao_pedido
```

To skip the 30-minute wait before the feedback request, set `WHATSAPP_FEEDBACK_DELAY_MINUTES=0` in `.env` and run `docker compose up -d` again.
