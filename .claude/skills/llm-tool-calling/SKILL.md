---
name: llm-tool-calling
description: LLM calls in the OpenAI-compatible Chat Completions format (this project uses Anthropic's compatibility endpoint) and tool calling: request and tool_calls shapes, the tool loop with a round cap, timeouts, retries, errors, and token and cost logging. Use when writing or debugging the LLM client, adding a tool, or when the model answers empty, invents data or loops.
---

# LLM calls and tool calling (Chat Completions format)

Reference for the LLM client of this bot. Every fact carries a source key (`[L1]`, `[L2]`, ...) that
points to an official page in the **Sources** table, read on **2026-11-23**. `[T1]` is the smoke test
described in section 8, run against the real API on the same date. What could not be confirmed is
marked **Not verified**. Never put API keys in this file. No SDK is used: the client is raw HTTP
with Guzzle, behind the `LlmClient` interface.

## 1. Request

- `POST {LLM_BASE_URL}/chat/completions`. For Anthropic the base URL is
  `https://api.anthropic.com/v1/` [L1, "Quick start example"]. That page only shows SDK calls and
  does not spell out the path or the header name; `https://api.anthropic.com/v1/chat/completions`
  with `Authorization: Bearer <key>` worked in the smoke test. [T1]
- A key not scoped to a workspace also needs the `anthropic-workspace-id` header on every request.
  [L1, "Getting started with the OpenAI SDK"] It was not needed in the smoke test. [T1]
- Body: `model`, `messages` with roles `system`, `user`, `assistant` and `tool` (the reference also
  lists `developer` and `function`), `tools`, `tool_choice`. [L2, "messages"]
- A tool is `{"type": "function", "function": {"name": ..., "description": ..., "parameters": ...}}`,
  with `parameters` as a JSON Schema. [L2] Anthropic supports `tools[].function.name`,
  `description` and `parameters`. [L1, "Request fields"]
- `tool_choice` accepts `"none"`, `"auto"`, `"required"` or a named function. [L2, "tool_choice"]
- Anthropic **supports**: `max_tokens`, `max_completion_tokens`, `stream`, `stream_options`,
  `parallel_tool_calls`, `stop`. It **ignores**: `logprobs`, `metadata`, `prediction`,
  `presence_penalty`, `frequency_penalty`, `seed`, `service_tier`, `audio`, `logit_bias`, `store`,
  `user`, `modalities`, `top_logprobs`, `reasoning_effort`, and `strict` in tool definitions. [L1,
  "Request fields", "API behavior"]
- System and developer messages are "hoisted and concatenated into the top-level `system` field".
  [L1, "API behavior"]
- **Project rules that follow from this:**
  - Send `tool_choice: "auto"`. Forced calls (`"required"` or a named function) are rejected on
    Claude Opus 5.5 and Claude Sonnet 5.5; use `"auto"` there. [L1, "tool_choice"] [L4]
  - Omit `temperature`: on Claude 4.7 and later "any value below 1 returns a 400 error". [L1,
    "Simple fields"]
  - Do not rely on `strict`: it is ignored, so validate every argument in code (section 4).

## 2. Response

- Read `choices[0].message`: either `content` (text) or `tool_calls[]`. Each tool call has `id`,
  `type` (`"function"`) and `function` with `name` and `arguments`; `arguments` is a **JSON
  string**, not an object. [L2, "tool_calls"]
- `finish_reason`: the OpenAI reference lists `stop`, `length`, `tool_calls`, `content_filter` and
  `function_call`. [L2] **Not verified verbatim:** the agent read that list from a summary of a long
  page. Anthropic lists `choices[].finish_reason` as supported with no value mapping. [L1] The smoke
  test returned `tool_calls` when the model called a tool. [T1]
- `usage`: `prompt_tokens`, `completion_tokens` and `total_tokens` are supported; the `*_details`
  objects are "Always empty". [L1, "Response fields"] [T1]
- `choices[].message.refusal` is "Always empty": do not use it to detect refusals. [L1]
- Claude 5 models think by default, and the response "doesn't include Claude's thinking". [L1,
  "Thinking support"] **Not verified:** whether thinking tokens are counted in `completion_tokens`.
- **Observed, not documented** [T1]: with a tool call, `message.content` was an empty string `""`,
  not `null`; tool call ids look like `toolu_...` (opaque: send them back unchanged); the response
  carries an `x-request-id` header, which is also what the compatibility page documents. [L1,
  "Header compatibility"] Treat `null` and `""` as the same, and log the request id.

## 3. The tool loop

1. Send `messages` with the `tools`.
2. If the reply has `tool_calls`, append the assistant message **as received** (with its
   `tool_calls`), then one `tool` message per call, each with its `tool_call_id`. [L2,
   "tool_call_id"]
3. Call again with the extended `messages`. The model may call tools again.
4. Stop at a text answer, or at the round cap.

- `parallel_tool_calls` is supported, so a single reply can hold several calls: answer every one.
  [L1]
- **Round cap (project rule, F7):** 3 rounds. If the cap is reached with no text answer, take the
  handoff path.

## 4. Do not trust the model

- "Note that the model does not always generate valid JSON, and may hallucinate parameters not
  defined by your function schema." [L2] [L3]
- Decode `arguments` with `json_decode(..., flags: JSON_THROW_ON_ERROR)`. Invalid JSON, a missing
  or wrongly typed argument, or an unknown tool name becomes an error `tool` message to the model
  (or the handoff path), never a crash.
- Validate each argument in the tool (type, length, format). `strict` does not do it for you.
- Empty `content` with no `tool_calls` is a failure: send the apology (F9), not an empty message.
- **Authorization lives in the tool code.** The tool receives the sender's phone number from the
  webhook and only returns that number's orders (F6). Never put it in the prompt.

## 5. Timeouts, retries and errors

- Guzzle options (Guzzle 7 documentation): `timeout` is the total time in seconds (default `0`, wait
  indefinitely); `connect_timeout` is the time to connect (default `0`); `read_timeout` applies
  only to streamed bodies. [L7, "timeout", "connect_timeout", "read_timeout"] Always set explicit
  values for the first two; reasoning models can take longer than a chat model.
- **Installed Guzzle is 8.2.0.** Its source adds timeout exceptions that the Guzzle 7 pages do not
  list [L8]:
  - `ConnectTimeoutException` (extends `ConnectException`): connect-phase timeout.
  - `NetworkTimeoutException` (extends `NetworkException`): no-response transport timeout.
  - `ResponseTimeoutException` (extends `ResponseTransferException`): timeout while receiving the
    response.
  - `ClientException` (4xx) and `ServerException` (5xx) extend `BadResponseException`, and are
    thrown while `http_errors` is `true`, its default. [L7, "Exceptions"] [L8]
- HTTP errors and types: 400 `invalid_request_error`, 401 `authentication_error`, 402
  `billing_error`, 403 `permission_error`, 404 `not_found_error`, 409 `conflict_error`, 413
  `request_too_large`, 429 `rate_limit_error`, 500 `api_error`, 504 `timeout_error`, 529
  `overloaded_error`. [L4, "HTTP errors"] Every error body has `type` and `message`. [L4, "Error
  shapes"]
- Anthropic's own SDK "retries connection errors, timeouts, and the statuses 408, 409, 429, and 500
  and above", and "retries a failed request up to two times (three attempts in all)". It waits as
  `retry-after` says when present; otherwise it "uses exponential backoff from 0.5 to 8 seconds". An
  `x-should-retry` header overrides the decision. [L4, "Retries"]
- **Retry rule (project):** retry only 429 and 5xx (including 529), once, after a wait; honor
  `retry-after` when it is present. [L1, "Header compatibility"] This is narrower than the SDK,
  which also retries 408 and 409; 529 is covered by "500 and above". [L4]
- **Do not retry the spend cap.** A tier cap gives a 429 with `enforced_spend_limit_reached` and no
  `retry-after`; a limit you set yourself gives a 400 `invalid_request_error` that starts with
  "You have reached your specified API usage limits". [L9, "Reaching your spend cap", "Setting your
  own spend limit"]
- **What the customer sees when the call finally fails (F9):** an apology message in Spanish; never
  an error text. The log keeps the status, the error type and the request id.

## 6. Cost

- Prices per million tokens, input / output [L5, "Model pricing"]:

| Model | ID | Input | Output |
|---|---|---|---|
| Claude Opus 5.5 | `claude-opus-5-5` | $4 | $20 |
| Claude Sonnet 5.5 | `claude-sonnet-5-5` | $2 | $10 |
| Claude Haiku 5.5 | `claude-haiku-5-5` | $0.10 | $0.50 (up to 100,000 tokens; $0.50 / $2.50 beyond) |

- Claude Opus 5.5: 1M-token context window and 128K maximum output. [L6, "Latest models"]
- Prompt caching is not supported through this layer, so there are no cache discounts. [L1, "API
  behavior"]
- Cost of a call = `prompt_tokens * input_price / 1e6 + completion_tokens * output_price / 1e6`.
  Log `usage` for every call (F10).
- **Measured:** the smoke test used 442 prompt and 52 completion tokens, about **$0.0028** on Opus
  5.5. [T1] **Estimate (assumptions, not a measurement):** a customer message with one tool call
  makes two calls, the second with a longer prompt (say 600 prompt and 80 completion tokens, about
  $0.004), so about **$0.007 per customer message**, or roughly 1,400 messages per $10, before
  evaluation runs.

## 7. Provider differences that affect the bot

- Anthropic's page says: "This compatibility layer is primarily intended to test and compare model
  capabilities, and is not considered a long-term or production-ready solution for most use
  cases." [L1] (note at the top of the page) This is why the client sits behind the `LlmClient` interface with a single
  adapter, and why a native adapter stays a future option.
- Limits that matter here: `strict` ignored, `refusal` always empty, `usage` details empty, no
  prompt caching, forced `tool_choice` rejected on Opus 5.5 and Sonnet 5.5, `temperature` below 1
  rejected on Claude 4.7 and later, thinking on by default and not returned. [L1]
- **Not verified:** how other OpenAI-compatible providers differ; none were read for this project.

## 8. Smoke test (one call, 2026-11-23)

Run from `agent-whatsapp-php/`. The key is read from `.env` inside a subshell and sent through a
header file descriptor, so it never appears on the command line or in the terminal. Never use
`curl -v` here: it prints request headers.

```bash
( set -a; . ./.env; set +a
  curl -sS --connect-timeout 10 --max-time 90 \
    -H @<(printf 'Authorization: Bearer %s\n' "$LLM_API_KEY") \
    -H 'Content-Type: application/json' \
    -d @request.json "${LLM_BASE_URL}/chat/completions" )
```

`request.json`, with `model` taken from `LLM_MODEL`:

```json
{
  "model": "claude-opus-5-5",
  "max_tokens": 1024,
  "messages": [
    {"role": "system", "content": "You are the customer service assistant of a dried chile store. Use the tools to look up orders. Never invent order data."},
    {"role": "user", "content": "Hola, quiero saber si mi pedido 1001 ya está en camino"}
  ],
  "tools": [{"type": "function", "function": {
    "name": "get_order_status",
    "description": "Look up the status of an order by its number.",
    "parameters": {"type": "object", "properties": {"order_id": {"type": "string", "description": "Order number"}}, "required": ["order_id"]}
  }}],
  "tool_choice": "auto"
}
```

**Result [T1]:** HTTP 200; `model` `claude-opus-5-5`; `finish_reason` `tool_calls`; `content` `""`;
`refusal` null; one tool call, `function.name` `get_order_status`, `arguments` a string,
`{"order_id": "1001"}`; `usage` 442 prompt, 52 completion, 494 total; an `x-request-id` header. The
call cost about $0.0028.

## Sources

All pages are official, consulted on **2026-11-23**, except L8 (local files of the installed
package) and T1 (the smoke test above).

| Key | URL or file |
|---|---|
| L1 | https://platform.claude.com/docs/en/api/openai-sdk |
| L2 | https://developers.openai.com/api/reference/resources/chat (reached from https://platform.openai.com/docs/api-reference/chat/create) |
| L3 | https://developers.openai.com/api/docs/guides/function-calling (reached from https://platform.openai.com/docs/guides/function-calling) |
| L4 | https://platform.claude.com/docs/en/api/errors |
| L5 | https://platform.claude.com/docs/en/about-claude/pricing |
| L6 | https://platform.claude.com/docs/en/about-claude/models/overview |
| L7 | https://docs.guzzlephp.org/en/stable/request-options.html and https://docs.guzzlephp.org/en/stable/quickstart.html (these pages document Guzzle 7) |
| L8 | `vendor/guzzlehttp/guzzle/CHANGELOG.md` (8.0.0) and `vendor/guzzlehttp/guzzle/src/Exception/` of the installed 8.2.0 |
| L9 | https://platform.claude.com/docs/en/api/rate-limits |

## Not verified (open items)

1. The explicit chat completions path and the authentication header name: the compatibility page
   shows only SDK calls. Confirmed by the smoke test only.
2. The list of `finish_reason` values and the `usage` field names in OpenAI's reference (read from a
   summary). The smoke test confirmed `tool_calls` and the three `usage` fields; `stop` and `length`
   were not observed.
3. Whether thinking tokens are counted in `completion_tokens`.
4. Official documentation for Guzzle 8: only the changelog and source of the installed 8.2.0 were
   checked.
5. How other OpenAI-compatible providers differ.
