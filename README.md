# Laravel webhook inbox: signed, idempotent, retried webhooks

[![CI](https://github.com/noyzidev/laravel-webhook-inbox/actions/workflows/ci.yml/badge.svg)](https://github.com/noyzidev/laravel-webhook-inbox/actions/workflows/ci.yml)

A small **Laravel 13 / PHP 8.3+** receiver for third-party webhooks that verifies HMAC signatures, ignores duplicate deliveries, processes events on a queue with bounded retries, and parks permanently failing events in a dead-letter state you can inspect and replay.

> **Lab project, not client code.** This is an original portfolio lab written to show how I approach webhook integrations. The provider ("acme") and its event types are fictional. It contains no client code, names, schemas, or data, and it publishes no performance numbers.

## The problem

Webhook providers deliver *at least once*. In practice that means:

- anyone who finds the URL can post fake events unless you verify a signature;
- a captured valid request can be replayed later;
- the provider retries on timeouts, so the same event arrives two or more times;
- your own processing fails sometimes (a downstream API is down), and an endless retry loop or a silently dropped event are both bad outcomes;
- a spike from one sender should not take down handling for others.

This lab implements one answer to each, small enough to read in an afternoon.

## What it does

| Concern | How it is handled | Where |
|---|---|---|
| Authenticity | HMAC-SHA256 over `"{timestamp}.{raw body}"`, constant-time compare (`hash_equals`) | `app/Webhooks/Signature.php`, `VerifyWebhookSignature` |
| Replay of captured requests | Timestamp is part of the signed string and must be within a tolerance window (default 300 s) | `VerifyWebhookSignature` |
| Secret rotation | Several secrets per source are accepted; add the new one, deploy, then drop the old one | `config/webhooks.php` |
| Duplicate deliveries | Unique `(source, event_id)` key; a repeat gets `200 duplicate` and is not queued again. Race-safe because the database enforces it | `WebhookController`, migration |
| Fast acknowledgement | The endpoint only validates and stores, then returns `202`. Work happens on the queue | `WebhookController`, `ProcessWebhookEvent` |
| Transient failures | Bounded retries with backoff (10 s, 60 s, 300 s, 900 s; 5 attempts by default) | `ProcessWebhookEvent` |
| Permanent failures | `UnrecoverableWebhookException` or an unknown event type skips retries and goes straight to `dead` | `ProcessWebhookEvent` |
| Dead letters | Status `dead` with the last error kept on the row; `webhooks:dead` lists, `webhooks:replay` re-queues | `app/Console/Commands` |
| Double processing | `WithoutOverlapping` lock per event, processed events are skipped, handler writes are upserts | job, `InvoicePaidHandler` |
| Noisy sender | Redis-backed rate limit per source (cache store), applied **after** signature checks so unsigned traffic cannot use up a real provider's budget | `routes/api.php`, `bootstrap/app.php` |

## Architecture

```text
provider ──POST /api/webhooks/{source}──▶ VerifyWebhookSignature ──▶ rate limit (per source)
                                                                          │
                                                          WebhookController: validate + INSERT
                                                          (unique source+event_id → duplicate = 200)
                                                                          │ 202
                                                                          ▼
                                                              queue ──▶ ProcessWebhookEvent
                                                                          │  handler lookup by event type
                                              ┌───────────────────────────┼─────────────────────────────┐
                                              ▼                           ▼                             ▼
                                         processed                retry w/ backoff             dead (no handler, bad
                                                                  (transient error)            payload, retries used up)
                                                                                                          │
                                                                                         webhooks:dead / webhooks:replay
```

Event statuses: `received` → `processing` → `processed`, or `dead`.

Demo handlers: `invoice.paid` upserts an `invoices` row; `lab.transient` (lab-only) fails twice then succeeds, so you can watch retries. Add your own by implementing `WebhookHandler` and registering the event type in `config/webhooks.php`.

## Setup

Requirements: PHP 8.3+, Composer. SQLite is enough for the tests.

```bash
git clone https://github.com/noyzidev/laravel-webhook-inbox.git
cd laravel-webhook-inbox
composer install
cp .env.example .env
php artisan key:generate
```

### Run the tests (no Docker, no Redis, no MySQL)

```bash
php artisan test            # PHPUnit on in-memory SQLite
vendor/bin/pint --test      # code style
vendor/bin/phpstan analyse  # Larastan, level 8
```

CI runs these three on PHP 8.3 and 8.4 for every push.

### Try it locally with Docker Compose (web + queue worker + MySQL + Redis)

```bash
docker compose up --build
```

This starts web, a `queue:work redis` worker, MySQL 8.4, and Redis 7. The Compose file uses throwaway demo values (secret `demo-secret`). It is a development stack, not a deployment recipe.

The web command uses `php artisan serve --no-reload`. Without that flag, Laravel does not pass `DB_CONNECTION`, `QUEUE_CONNECTION`, or `CACHE_STORE` through to the PHP built-in server when a `.env` file exists, so a bind-mounted host `.env` (for example sqlite + `sync`) would silently win over the Compose environment.

Then, in another terminal:

```bash
BODY='{"id":"evt_1","type":"invoice.paid","data":{"invoice_id":"inv_9","amount_cents":1999,"currency":"usd"}}'
docker compose exec web php artisan webhooks:sign acme "$BODY"
# prints X-Webhook-Timestamp and X-Webhook-Signature, then:
curl -i -X POST http://localhost:8000/api/webhooks/acme \
  -H 'Content-Type: application/json' -H 'Accept: application/json' \
  -H 'X-Webhook-Timestamp: <value>' -H 'X-Webhook-Signature: <value>' \
  -d "$BODY"
```

Send it twice: the first call returns `202 accepted`, the second `200 duplicate`. The worker should then mark the event `processed` and insert the invoice. An event type with no handler (try `no.such.event`) goes to `dead` after one attempt; `php artisan webhooks:dead` lists it and `webhooks:replay` re-queues it. To watch retries, POST a `lab.transient` event: it fails twice, is released back to Redis with backoff, and succeeds on the third attempt. Backoff defaults to 10s, 60s, 300s, 900s; you can shorten it for a demo with `WEBHOOK_BACKOFF_SECONDS=1,1,1`.

This Docker path (Compose stack, Redis-backed worker, retries, dead-letter, replay, and Redis rate limiting) has been run end-to-end.

Without Docker you can do the same with `php artisan serve`, a `WEBHOOK_ACME_SECRETS` value in `.env`, and `QUEUE_CONNECTION=sync`.

### Operating it

```bash
php artisan webhooks:dead           # list dead-lettered events and their last error
php artisan webhooks:replay         # re-queue all dead events (after fixing the cause)
php artisan webhooks:replay 42      # re-queue one
```

## Tests

The PHPUnit suite covers:

- signature: valid, tampered body, wrong secret, rotated (old) secret, missing headers, stale timestamp, unknown source;
- idempotency: duplicate delivery acknowledged but stored and queued once, same event id from different sources is not a duplicate, end-to-end side effect applied once;
- retry and dead letter: retry policy values, transient errors propagate for retry, the lab.transient handler succeeds on the third attempt, exhausted retries dead-letter, unknown type and malformed payload dead-letter immediately, processed events are never re-applied;
- replay and listing commands;
- rate limiting per source, and unsigned traffic not consuming the budget.

## Limits and honest notes

- **Store-then-enqueue is not atomic.** If the process dies between the insert and the queue push, the event stays `received` and the provider's retry will be answered `duplicate`. A transactional outbox or a sweeper that re-queues old `received` rows would close that gap; this lab does not include one.
- Retry timing and the dead-letter step rely on Laravel's queue worker semantics. The PHPUnit suite exercises the job logic directly and with the `sync` driver. The Docker Compose stack has also been run end-to-end against a real `queue:work redis` worker (retries, dead-letter, and replay) and a Redis cache store (per-source rate limiting). Default backoff intervals (10s, 60s, 300s, 900s) were not waited out on that worker; the live retry check used `WEBHOOK_BACKOFF_SECONDS=1,1,1`.
- The rate limit uses the default cache store. With the `database` or `file` store it still works but is slower; use Redis for anything real.
- Only one signature scheme (`v1`, HMAC-SHA256) is implemented. Real providers differ in header names and formats; adapting `VerifyWebhookSignature` per provider is expected.
- No authentication UI, metrics, or admin panel. Dead events are managed through Artisan.

## License

MIT. See [LICENSE](LICENSE).
