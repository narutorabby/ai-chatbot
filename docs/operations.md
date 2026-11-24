# Local operations

The Compose stack starts MySQL, waits until the app's database credentials can run a query, and then starts Laravel. Laravel initializes its application key in the `app-state` volume and runs migrations before serving requests. The worker starts after the app health check passes.

| Variable | Default or use |
| --- | --- |
| `OPENAI_API_KEY` | Empty by default. Set locally for live responses. |
| `CHAT_PROVIDER` | `openai` by default. Set to `groq` for a local Groq live test. |
| `GROQ_API_KEY` | Empty by default. Required when Groq is selected. |
| `GEMINI_API_KEY` | Optional. Enables semantic retrieval after articles have been indexed. |
| `KNOWLEDGE_MIN_SIMILARITY` | Initial cosine cutoff, 0.55. Tune against live evaluation questions. |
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
