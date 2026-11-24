# Architecture

## Milestone 1 request flow

```mermaid
sequenceDiagram
    participant V as Vue chat
    participant L as Laravel
    participant D as MySQL
    participant O as OpenAI Responses API
    V->>L: POST /chat/messages (text, turn UUID)
    L->>D: Save customer message
    L->>D: Read up to six earlier messages
    L->>O: Instructions and recent context
    alt Completed response
        O-->>L: Items and token usage
        L->>D: Save assistant reply
        L-->>V: Recent transcript
    else Provider failure
        L-->>V: Retryable error and saved transcript
    end
```

Laravel serves a Blade shell that mounts Vue and supplies the session's initial transcript. This keeps the first single-screen flow on one origin and uses Laravel's web middleware for CSRF and session cookies. Inertia can be introduced when the admin area needs page navigation and shared layouts.

| Table | Purpose | Constraints |
| --- | --- | --- |
| `conversations` | One thread per initialized chat session once the visitor sends a message | Internal primary key and unique public UUID reserved for future references |
| `messages` | Customer and assistant messages | Conversation foreign key with cascade, an index on conversation and message ID, and a unique key on conversation, turn UUID, and role |
| `sessions` | Stores the server-owned conversation reference | Chat endpoints derive ownership from session state |
| `cache`, `cache_locks` | Rate-limit counters and session request locks | MySQL-backed through Laravel's database cache store |
| `jobs`, `failed_jobs` | Queue infrastructure for the upcoming webhook | Laravel's standard migrations |

The API accepts a turn UUID and message text. Laravel serializes requests for the same session. The database allows one customer message and one assistant message per turn. Reusing a completed turn returns the transcript and skips the provider request. After an upstream error, retrying the same turn reuses the saved customer message. A crash between the provider response and saving it can repeat an upstream request, even though the database constraints prevent duplicate messages.

The interface shows the latest 50 messages. Model input includes up to six earlier messages plus the current question. The two limits serve different purposes. Transcript storage supports history, while a bounded prompt controls request size.

## First retrieval checkpoint

`knowledge_articles` stores the seeded policy under the unique slug `returns-policy`. The retriever matches a short list of returns phrases in the current question, then looks up the article. Laravel sends the article text with the model instructions and saves the exact article snapshot as nullable `messages.source`. The chat displays that snapshot as **Source consulted**, including after an article edit or page refresh.

Phrase matching remains available when embeddings are unconfigured, unindexed, or temporarily unavailable. With a Gemini key and indexed articles, the app embeds the current question, compares it with each eligible article vector using cosine similarity, and takes the highest-scoring result above the threshold. Each vector has a model ID and a content hash, so edits invalidate the prior vector until it is reindexed. The source display records the article consulted, and evaluation checks whether it supports the answer.

## Automatic handoff

Laravel marks a conversation for human support when no article meets the retrieval criteria, when a refund question matches the return-eligibility article, or when the model returns the abstention marker. The app commits the timestamp, reason, and visitor-facing message together. Later customer messages remain in the transcript and skip both model calls. Provider outages still produce a retryable error for sourced questions.

Handoff also writes one `support.escalated` event and, when configured, a delivery job in the same MySQL transaction. The application and database queue share a connection, so the worker can only see the job after the handoff commits. The event table enforces uniqueness per conversation and event type.

## Human support inbox

Laravel session authentication and the `manage-support` gate protect the Blade inbox. The `users.is_admin` flag defaults to false. Only handed-off conversations are addressable through the inbox. An admin reply is a `support` message attributed to `messages.author_id`. The `conversations.resolved_at` timestamp closes the thread and moves it to the resolved view.

Replies and resolution lock the conversation row before writing, as do subsequent customer messages in a handed-off conversation. A customer refresh reads support replies using the original session's conversation ID. Starting a new chat clears that session reference while retaining the earlier transcript in the inbox.

## Knowledge-base administration

The same admin gate protects article management. Articles can be draft, published, or archived. Both retrieval paths filter to published articles. The UI and CLI use the same indexing service. It skips current embeddings and checks that the saved title, body, and status still match before writing a generated vector. The retriever checks the content hash before using an embedding. A policy edit therefore retains the old citation in past chats and keeps its old vector out of semantic search.
