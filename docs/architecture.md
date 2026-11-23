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

## Planned additions

Milestone 2 adds published knowledge articles and their embeddings, citation snapshots, handoff state, and persisted webhook events. The first retrieval implementation will rank short article vectors in PHP. Review the evaluation set before choosing a relevance cutoff. The worker is already part of Compose and will deliver webhook jobs once handoff is implemented.
