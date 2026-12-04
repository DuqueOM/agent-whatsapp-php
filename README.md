# agent-whatsapp-php

> A security-conscious WhatsApp customer-service agent for a fictional store, built with PHP 8.3, MySQL, and an LLM.

**Status: skeleton in progress.** The HTTP entry point and health check are available; the WhatsApp workflow, persistence, and LLM features remain roadmap work. See the [roadmap](docs/ROADMAP.md) for planned work and current tracking.

## What works today

The application enters through `public/index.php` and routes requests through a small HTTP kernel.

- `GET /health` returns `200` with `{"status":"ok"}`.
- Other methods on `/health` return `405` and advertise `Allow: GET`.
- Unknown paths return a JSON `404` response.
- A migration runner applies SQL files in order and records completed files; see the [development guide](docs/DEVELOPMENT.md) for usage and recovery precautions.

This is an application skeleton, not yet a WhatsApp agent. It does not yet verify or process webhooks, store messages, send replies, or call an LLM.

## Run locally

The project uses Docker Compose for its development environment; PHP, Composer, and the quality tools run inside the app container. For setup, commands, tests, and checks, follow [the development guide](docs/DEVELOPMENT.md).

After completing the initial setup described there, start the services with:

```bash
docker compose up -d --build
```

The app is available at `http://localhost:8088` by default. Change the port with `APP_PORT` in `.env`.

## Current request flow

1. The PHP built-in server sends dynamic requests to `public/router.php`.
2. The router loads `public/index.php`.
3. The front controller reads the request method and path, then invokes `App\\Http\\Kernel`.
4. The kernel returns a JSON response for `GET /health`, unsupported health methods, or unknown paths.
5. The front controller writes the response status, headers, and body.

## Next work

The migration runner is under review as part of the skeleton milestone. Subsequent milestones cover Meta webhook verification and signatures, message persistence and idempotency, WhatsApp sending, LLM tool calls with ownership checks, human handoff, and evaluation.

## Project scope

The intended product is deliberately narrow: a WhatsApp support agent that can answer order-status requests using constrained tools and hand conversations to a human when needed. It is not a general-purpose chatbot platform.

The stack includes PHP 8.3, MySQL 8.4, Docker Compose, Guzzle, PHPUnit, PHP_CodeSniffer, and PHPStan. Secrets stay in the local `.env` file and must never be committed.
