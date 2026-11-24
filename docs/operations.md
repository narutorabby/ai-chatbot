# Local operations

The Compose stack starts MySQL, waits until the app's database credentials can run a query, and then starts Laravel. Laravel initializes its application key in the `app-state` volume and runs migrations before serving requests. The worker starts after the app health check passes.

| Variable | Default or use |
| --- | --- |
| `OPENAI_API_KEY` | Empty by default. Set locally for live responses. |
| `CHAT_PROVIDER` | `openai` by default. Set to `groq` for a local Groq live test. |
| `GROQ_API_KEY` | Empty by default. Required when Groq is selected. |
| `GEMINI_API_KEY` | Optional. Enables semantic retrieval after articles have been indexed. |
| `KNOWLEDGE_MIN_SIMILARITY` | Initial cosine cutoff, 0.55. Tune against live evaluation questions. |
| `SUPPORT_WEBHOOK_URL` | Optional fixed destination for new handoff events. Use HTTPS for a real receiver. |
| `SUPPORT_WEBHOOK_SECRET` | Shared HMAC signing secret. Required when delivery is enabled. |
| `GROQ_MODEL` | `openai/gpt-oss-20b` by default. |
| `OPENAI_MODEL` | `gpt-5-mini`. A replacement model must support the Responses API with low reasoning effort. |
| `APP_PORT` | `8000`, published only to loopback |
| `APP_URL` | `http://localhost:8000`. Update it if you change the host port. |
| `DB_PASSWORD`, `MYSQL_ROOT_PASSWORD` | Local development credentials passed to the relevant services. MySQL applies them when initializing an empty data volume. |

The Docker build context excludes `.env` files. Compose passes the OpenAI secret to the app container at runtime. The chat page shows whether a key is configured. Full Compose configuration and container inspection output can contain the key.

The development server runs with `--no-reload` so its PHP child process inherits the container environment. Laravel still receives configuration changes when Compose recreates the container.

## Troubleshooting

| Symptom | Check |
| --- | --- |
| Docker daemon unavailable | Start Docker Desktop and run `docker version`. Verify that both client and server are listed. |
| Port 8000 is in use | Change `APP_PORT` and `APP_URL` in `.env`, then run `docker compose up --detach --wait`. |
| App or database unhealthy | Run `docker compose ps` and `docker compose logs --tail=100 app mysql`. |
| Chat is disabled | Set the key for the selected provider in `.env` and run `docker compose up --detach --wait` to recreate the app with the updated environment. |
| Reply unavailable | Check `docker compose logs --tail=100 app` for the upstream status and request ID. Check project billing or model access when relevant, then retry from the chat. |
| Frontend or PHP edits are missing | Rebuild with `docker compose up --build --detach --wait`. |

Compose is the local development setup. A public environment will need HTTPS, a production PHP runtime, secrets managed by the host, supervised queue execution, and a shared spend limit for anonymous traffic. The local app already limits message size, recent context, output tokens, and requests per minute per source address.

## Milestone 1 verification

- Docker Desktop on Windows started Laravel, MySQL, and the queue worker. The chat page and bundled CSS and JavaScript returned HTTP 200.
- A chat request with an invalid CSRF token returned HTTP 419. With a valid session and an empty API key, the endpoint returned HTTP 503.
- The isolated Laravel suite passed 10 tests and 74 assertions. It covers validation, request limits, recent conversation context, persistence, retries, incomplete replies, and routing to Groq with simulated provider responses.
- A live Groq request with `openai/gpt-oss-20b` returned HTTP 200. Both messages were restored from MySQL on refresh. The app logged 117 input tokens and 67 output tokens for this smoke test.

## Handoff webhook

The worker sends a JSON POST containing `id` (event UUID), `type` (`support.escalated`), `conversation_id` (public UUID), and `reason` (machine-readable code). It sends no transcript or customer contact details. It includes these headers:

| Header | Meaning |
| --- | --- |
| `X-Trailcase-Event-Id` | Stable UUID for deduplication |
| `X-Trailcase-Timestamp` | Unix seconds for the current delivery attempt |
| `X-Trailcase-Signature` | `sha256=` followed by HMAC-SHA256 of the timestamp, a literal period, and the raw request body |

Receivers should verify the HMAC with a constant-time comparison, reject stale timestamps, and deduplicate by event UUID before performing side effects. A receiver that already processed an event should return a 2xx response for the duplicate. Each retry keeps the same event ID and JSON body and signs it with a fresh timestamp.

The worker allows three total attempts. Connection failures, HTTP 408 and 429, and server errors retry after 5 and then 15 seconds. A 2xx response marks the event delivered. Other responses fail the job immediately. Inspect `webhook_events` for status, attempt count, and the last HTTP status. Without both settings, new handoffs record a skipped event. Enable delivery before creating a new test handoff.

### Verify locally

In your local `.env`, set `SUPPORT_WEBHOOK_URL=http://app:8090/events` and a temporary `SUPPORT_WEBHOOK_SECRET`. Run:

```sh
docker compose up --build --detach --wait
docker compose exec -d app sh -c 'php -S 0.0.0.0:8090 tests/Fixtures/webhook-receiver.php >/tmp/trailcase-webhook.log 2>&1'
```

Ask **If I return it, am I guaranteed a refund?** in a fresh chat. After the worker retries, run `docker compose exec -T app cat /tmp/trailcase-webhook.log`. The receiver validates the signature, simulates a 503, then returns 204 for the same event ID. Close the test receiver by removing the temporary settings and rerunning `docker compose up --detach --wait`.

The local Docker smoke test verified both signatures and observed HTTP 503 followed by HTTP 204 for the same UUID. The Laravel suite passed 16 tests and 146 assertions, including event uniqueness and retry state.

## Support inbox access

Create an admin with `docker compose exec app php artisan support:create-admin admin@example.test`. Enter a password of 12–72 bytes at the hidden prompt. There is no seeded admin password. The command refuses an email address already in use. Sign in at `/support` in a separate browser session from the customer chat.

An admin can view open and resolved handoffs, reply to open conversations, and resolve them. Customer messages and support replies share the same transcript. Customers refresh to see replies and can start a new chat after resolution.

The Docker suite passed 19 tests and 189 assertions, including guest and non-admin access checks. A MySQL smoke test used separate customer and admin sessions to verify handoff, sign-in, a human reply, resolution, and customer refresh.

## Manage knowledge articles

Sign in to `/support/knowledge` as an admin. New articles open as drafts in the form. Set the status to **Published** and save before selecting **Index saved article**. This button sends the saved text to Gemini and shows whether the vector is current. If you edit the title or text, index the saved version again. If indexing fails, the article stays saved and the previous vector remains ineligible for semantic search until reindexing succeeds.

Use **Archived** to remove an article from retrieval. With Gemini configured, `docker compose exec app php artisan knowledge:index` indexes all published articles whose content or model has changed. The built-in phrase matcher is limited to the original returns article, so newly published articles need indexing to appear in chat.

The Docker suite passed 22 tests and 215 assertions. A live MySQL, Gemini, and Groq test created a draft shipping article, published and indexed it, verified a sourced five-business-day reply, and archived the article.
