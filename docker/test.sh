#!/bin/sh
set -eu

export APP_ENV=testing
export DB_CONNECTION=sqlite
export DB_DATABASE=:memory:
export CACHE_STORE=array
export SESSION_DRIVER=array
export QUEUE_CONNECTION=sync
export OPENAI_API_KEY=
export GROQ_API_KEY=
export GEMINI_API_KEY=
export SUPPORT_WEBHOOK_URL=
export SUPPORT_WEBHOOK_SECRET=
export CHAT_PROVIDER=openai

exec sh docker/entrypoint.sh vendor/bin/phpunit "$@"
