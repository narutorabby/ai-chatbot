# Trailcase Support

Trailcase is a fictional luggage store used to demonstrate AI-assisted customer support. The first milestone runs a chat turn from a Vue interface through Laravel and OpenAI, saves the result in MySQL, and restores the transcript on refresh.

## Run locally

You need Docker Desktop or Docker Engine with Compose v2. Live chat uses OpenAI by default. The page and automated tests run without a key, and Groq is available for local live testing.

1. Copy `.env.example` to `.env`. Run `Copy-Item .env.example .env` in PowerShell or `cp .env.example .env` in a POSIX shell.
2. Set `OPENAI_API_KEY` in `.env` for live chat.
3. Run `docker compose up --build --detach --wait`.
4. Open [http://localhost:8000](http://localhost:8000) and ask **How long do I have to send it back?** Refresh to verify that the transcript persists. Try each handoff example in a fresh private window.

The first run downloads base images, builds the Vue assets, initializes MySQL, and applies migrations automatically. Subsequent source changes require a rebuild. Stop the containers with `docker compose down`. Docker retains the local database and Laravel application key in named volumes.

To try Groq locally, set `CHAT_PROVIDER=groq` and `GROQ_API_KEY` in `.env`, then run `docker compose up --detach --wait`. Use a key from the [GroqCloud console](https://console.groq.com/keys).

## Try the support inbox

Create a local administrator and enter a password at the hidden prompt:

```sh
docker compose exec app php artisan support:create-admin admin@example.test
```

Ask **If I return it, am I guaranteed a refund?** in a fresh chat. In a separate browser session, sign in at [localhost:8000/support](http://localhost:8000/support), open the handoff, send a reply, and resolve it. Refresh the customer chat to see the human reply and resolved state.

Open **Knowledge base** from the support navigation to create or edit an article. Save it as **Published**, then choose **Index saved article** if Gemini embeddings are configured. Archive an article to remove it from future searches. Earlier chat replies retain their original source excerpts.

## Test

```sh
docker compose exec -T app sh docker/test.sh
```

The feature tests use an in-memory SQLite database and stub OpenAI responses. The Compose startup runs the actual migrations against MySQL.

## Project documentation

- [Architecture](docs/architecture.md) describes the request flow, schema, and choices that keep the deployment small.
- [AI and evaluation](docs/ai-and-evaluation.md) explains the first API request and how to inspect it, with evaluation cases for the retrieval milestone.
- [Operations](docs/operations.md) covers environment variables, logs, credentials, request failures, and signed webhook verification.

## Milestones

| Milestone | Scope |
| --- | --- |
| 1 | Docker setup, chat interface, server-side API integration, persisted transcript, and retry handling |
| 2 | Knowledge articles, semantic retrieval, citations, human handoff, and signed webhook |
| 3 | Admin inbox and article management, public HTTPS demo, and completed evaluation report |
