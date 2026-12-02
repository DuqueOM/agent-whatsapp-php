# agent-whatsapp-php

> A small, security-conscious WhatsApp customer-service agent built with PHP 8.3, MySQL and an LLM.
>
> **Status: work in progress — M0 (Setup).** This README describes the intended product; the features below are the project target, not a claim that they are already implemented. Follow the [roadmap](docs/ROADMAP.md) for implementation status.

## What it does

The goal is to build a WhatsApp support agent for a fictional store. Customers will be able to ask about their orders in natural language, while the agent uses narrowly scoped tools to retrieve reliable order data.

The planned behavior:

- Receive messages through the official Meta WhatsApp Cloud API.
- Verify webhook challenges and validate incoming request signatures.
- Persist conversations and messages in MySQL, support Unicode/emoji, and process each WhatsApp message ID only once.
- Use an LLM with two tools: `get_order_status(order_id)` and `handoff_to_human(reason)`.
- Authorize order lookups against the sender's phone number. Another customer's order must be indistinguishable from a nonexistent order.
- Hand conversations to a human when requested, when the agent invokes the handoff tool, or when the tool-call limit is reached. The bot remains silent until the conversation is explicitly released.
- Handle unsupported media with a clear text-only notice and recover from LLM failures with a friendly apology.
- Log operational metadata (masked phone, latency, token usage and tools) without logging message content or full phone numbers.

This is intentionally of focused project—not a general-purpose chatbot platform.

## How to run it

### Prerequisites

- Docker and Docker Compose
- PHP 8.3 and Composer 
- Meta WhatsApp Cloud API test credentials
- An API key for an OpenAI-compatible chat-completions provider

### Local setup

```bash
cp .env.example .env
# Edit .env and add the Meta, LLM and database credentials.
docker compose up -d --build
```

The Compose setup provisions the PHP 8.3 application container and MySQL 8.4. The app is published on localhost (default port `8088`; change it with `APP_PORT`). Services are bound to localhost rather than exposed on all network interfaces.

**Current limitation:** the project is still in its setup milestone. The HTTP front controller, migrations, and complete testable application flow are roadmap work; a successful container start does not yet mean the WhatsApp agent is ready to receive messages.

Once the skeleton milestone is complete, the intended verification commands are:

```bash
composer install
composer test
composer check
```

## How a message flows

1. Meta calls `public/index.php`; the webhook layer verifies the request and its signature before processing it.
2. The message parser extracts the sender, WhatsApp message ID and content; the persistence layer stores it once in MySQL.
3. The conversation handler checks ownership/handoff rules and, when appropriate, calls the LLM using `prompts/system.md`.
4. The agent may call only `get_order_status` or `handoff_to_human`; tool arguments and order ownership are validated in application code.
5. The WhatsApp client sends the reply, the outbound message is persisted, and privacy-safe operational metadata is logged.

The concrete classes and file boundaries will be documented as the implementation lands.

## Evaluation

The planned evaluation suite lives in `evals/cases.jsonl` and runs through `bin/run-evals.php`. It will report pass rates by category and the cost of each run.

## What I would do next

The next priority is to finish **M1 — Skeleton**: complete the HTTP entry point, health endpoint, database migration runner, first passing test, and contributor commands. Then implement webhook verification (M2), signature validation (M3), and message persistence (M4) before connecting the LLM.

The project deliberately limits scope: roughly 1,500 PHP lines in `src/`, no queues, dashboard, RAG, fine-tuning, multi-tenant layer or Kubernetes. At most one optional extension may be considered after the core acceptance criteria are met.

## How it was built

The stack is PHP 8.3, Composer, Guzzle 8, MySQL 8.4, Docker Compose, PHPUnit, PHP_CodeSniffer (PSR-12) and PHPStan level 6.

Development follows a human-owned-core approach with Claude Code as a pair-programming assistant: AI-assisted scaffolding, configuration, fixtures and test suites are reviewed line by line; security-sensitive behavior, persistence rules, agent logic, handoff rules, prompts and evaluation cases remain DuqueOM-owned. The roadmap tracks small, testable changes and requires tests, static checks and secret hygiene before a card is considered done.
