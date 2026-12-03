---
name: whatsapp-cloud-api
description: Meta WhatsApp Cloud API for this bot: webhook verification, the X-Hub-Signature-256 signature, message and status payload shapes, sending text, the 24-hour window, the test number and tokens, Meta retries and idempotency. Use when touching the webhook or the send client, or when debugging messages that do not arrive, arrive twice or get no reply.
---

# WhatsApp Cloud API (Meta)

Reference for the webhook and the send client of this bot. Every fact carries a source key
(`[S1]`, `[S2]`, ...) that points to an official page in the **Sources** table at the end, read on
**2026-11-23**. What the official pages did not confirm is marked **Not verified**. Operational
notes that do not come from Meta's documentation are labelled as such. Never put tokens, secrets
or real phone numbers in this file.

## 1. Setup

- **Test number.** A test business phone number is "generated and registered for you automatically"
  when you finish the Get Started steps. [S1] [S9]
- **Recipients of the test number.** In the API Setup step you add a *To* phone number that
  receives the test message. [S1, Step 3] **Not verified:** how many recipients are allowed and how
  a recipient is verified (not stated on the pages read).
- **Temporary access token.** It "expires quickly and is not suitable for development purposes."
  [S1, Step 5] User tokens "expire quickly, so you have to keep generating a new one every few
  hours." [S8] The dashboard generates a new one each time the API Setup panel is opened. [S8]
  **Not verified:** the exact lifetime in hours (no number is given).
- **System user token (permanent).** Create a system user and generate a token for the WhatsApp
  Business Platform; system tokens "are long-lived". Permissions required: `business_management`,
  `whatsapp_business_messaging`, `whatsapp_business_management`. [S1, Step 5] [S8]
- **App Secret.** App Dashboard > Basic Settings. It must "be stored securely", and it is "not
  possible to programmatically rotate" it; reset it in the same panel. [S11]
- **Phone number ID.** The identifier of the business number in the API. It appears next to the
  display phone number in the webhook `metadata`, and it is the path segment of the send URL.
  [S5] [S6] Keep both the test phone number ID and the Messaging account ID. [S1, Step 3]
  The documentation does not define the term in one sentence.

## 2. Webhook verification (GET)

- Meta sends a GET with the query parameters `hub.mode` (value `subscribe`), `hub.challenge` and
  `hub.verify_token`. [S3, "GET requests"]
- Compare `hub.verify_token` with the verification string stored on your server. [S3, "Validation"]
- Valid request: respond **200** with the `hub.challenge` value as the body. [S3, "Response"]
- Invalid request: respond with a 400-level status ("or anything other than status 200"). Meta then
  treats the endpoint as unverified and sends no webhooks. [S3, "Response"] This project answers
  **403** (a 400-level code).
- Callback URL and verify token are entered in **App Dashboard > WhatsApp > Configuration**. The
  `messages` field is subscribed in the same panel. [S3, "Configure webhooks"] [S2, "Fields"] For
  apps created with the "Connect with customers through WhatsApp" use case, the path is
  App Dashboard > Use cases > Customize > Configuration. [S2] [S12]
- Endpoint requirements: public server, HTTPS with a valid TLS certificate (self-signed
  certificates are not supported), answers GET and POST. [S3, "TLS/SSL"]
- Some webhooks are not sent while the app is in **Dev** mode; use **Live** mode. [S2,
  "Troubleshooting"]
- **Not verified:** a maximum response time for the endpoint (not stated). Respond 200 fast and do
  the slow work afterwards.

## 3. Signature (POST)

- Header: `X-Hub-Signature-256`, value format `sha256=<hash>`. [S3, "POST requests"]
- Algorithm: HMAC-SHA256 computed "using the post body payload and your app secret as the secret
  key". Compare your hash with everything after `sha256=`. [S3] [S4, "Validating Payloads"]
- Match: "If the signatures match, the payload is genuine", respond 200. No match: consider the
  payload invalid and respond with a status other than 200. [S3] [S4]
- **Not verified:** whether the signed bytes use escaped Unicode or lowercase hex for non-ASCII
  characters, and whether Meta recommends a constant-time comparison (both undocumented on the
  pages read).
- **Project rule (not from Meta):** compute the HMAC over the **raw request body bytes**, before
  any JSON decoding or re-encoding, and compare with `hash_equals`. Validate before processing
  anything.

## 4. Payload shapes

Common envelope: `object` = `"whatsapp_business_account"` > `entry[].id` > `changes[].value`;
`changes[].field` = `"messages"`. [S5, "Payload structures"]

**Incoming text message** (assembled from the documented field paths; compare with the complete
examples on [S5]; values are placeholders):

```json
{
  "object": "whatsapp_business_account",
  "entry": [{
    "id": "<WABA_ID>",
    "changes": [{
      "field": "messages",
      "value": {
        "messaging_product": "whatsapp",
        "metadata": { "display_phone_number": "<BUSINESS_NUMBER>", "phone_number_id": "<PHONE_NUMBER_ID>" },
        "contacts": [{ "profile": { "name": "<NAME>" }, "wa_id": "<CUSTOMER_WA_ID>" }],
        "messages": [{
          "from": "<CUSTOMER_WA_ID>",
          "id": "wamid.<ID>",
          "timestamp": "<UNIX_SECONDS_AS_STRING>",
          "type": "text",
          "text": { "body": "<TEXT>" }
        }]
      }
    }]
  }]
}
```

Fields the bot uses: `messages[].from`, `messages[].id` (the `wamid`), `messages[].timestamp`
(a string of Unix seconds), `messages[].type`, `messages[].text.body`, `contacts[].profile.name`.
The pages also show `messages[].from_user_id`, `contacts[].wa_id` and others; the bot ignores
what it does not use. A key may be missing: read defensively. [S5]

**Status update.** Same envelope, but `value` holds `statuses[]` instead of `messages[]`:

```json
{ "statuses": [{ "id": "wamid.<ID>", "status": "delivered", "timestamp": "<UNIX_SECONDS_AS_STRING>", "recipient_id": "<CUSTOMER_WA_ID>" }] }
```

- `statuses[].id` is the `wamid` of the **outgoing** message. `status` is `sent`, `delivered` or
  `read`; a failed send arrives with `status` set to `failed`. [S5] [S6]
- "each outgoing message can have up to three separate webhooks (one for a status of sent, one for
  delivered, and one for read)." [S5, "Outgoing messages"]
- Status webhooks carry no customer text: they must not start a conversation turn. This is a
  project rule (F3, F8).

## 5. Sending a text message

- `POST` to the server `https://graph.facebook.com`, path `/{Version}/{Phone-Number-ID}/messages`.
  [S6a]
- Headers: `Authorization` with a `Bearer` token, and `application/json` as the content type.
  [S6a]
- Minimal body: `messaging_product` = `"whatsapp"`, `recipient_type` = `"individual"`, `to`,
  `type` = `"text"`, `text.body` (`text.preview_url` is optional). [S6]
- Phone format: the docs "highly recommend" including the plus sign and country calling code in
  `to`. If the plus sign is omitted, the business number's country calling code is prepended to
  the customer's number. [S6, "WhatsApp user phone number formats"]
- Success response: `messaging_product`, `contacts[]` (`input`, `wa_id`), `messages[]` (`id`, the
  `wamid`). "This response only indicates that the API successfully accepted your request": it does
  not mean delivered; delivery is reported by status webhooks. [S6, "Response syntax"]
- **Graph API version.** The changelog says "The latest Graph API version is" **v27.0**,
  introduced on "November 4, 2026". [S10] The documentation examples use different versions (v27.0 in [S6], v23.0 in [S1]). Keep it
  configurable (`WHATSAPP_GRAPH_VERSION`) and check the changelog before the M5 work.
- **Common errors** [S7]:

| Code | Meaning in the docs | Note |
|---|---|---|
| 190 | "Your access token has expired." | Get a new token |
| 131047 | More than 24 hours since the recipient last replied | Send a template instead |
| 130429 | Cloud API message throughput reached | Retry later or send less often |
| 4 | The app reached its API call rate limit | |
| 80007 | The WhatsApp Business Account reached its rate limit | |
| 131056 | Too many messages from the sender to the same recipient in a short time | |
| 131048 | Restriction on how many messages this number can send | |
| 131026 | Unable to deliver; for example the recipient is not a WhatsApp number | |
| 130403 | The business was blocked by the user | "Do not retry" |

  Errors arrive "synchronously as a Graph API response, asynchronously via Webhook, or sometimes
  through both methods." [S7] **Not verified:** error **131030** ("recipient not in allowed
  list"): it does not appear in the error-codes pages read.

## 6. The 24-hour window and templates

- When a user messages or calls the business, a 24-hour timer called the **customer service
  window** starts; if the user writes again before it expires, it resets to 24 hours. [S6,
  "Customer service windows"]
- Inside the window the business can send free-form service messages without pre-approval.
  Outside it, "you can only send pre-approved template messages." [S6]
- Templates are **out of scope** for this project: the bot only answers inside the window.

## 7. Meta retries and idempotency

- If the endpoint answers anything other than 200, Meta "retries delivery with decreasing
  frequency until the request succeeds, for up to 7 days." [S2, "Webhook delivery failure"] [S3,
  "Batching"]
- "These retries can result in duplicate webhook notifications", and "Your server should handle
  deduplication in these cases." [S2] [S3]
- **Source conflict:** the general Graph API page says retries run "over the next 36 hours" and
  unacknowledged responses are dropped after 36 hours. [S4, "Frequency"] The WhatsApp pages say 7
  days; this file uses 7 days for WhatsApp. Either way the consequence is the same.
- **Project rule (F3):** store each `wamid` with a unique key and answer 200 quickly. A repeated
  `wamid` must not be processed or answered twice.
- Webhook payloads can be up to 3 MB, and a batch can hold up to 1000 updates: handle each entry
  on its own. [S2, "Payload size"] [S3, "Batching"]

## 8. Traps

- **Mexico and Argentina numbers.** The docs say only: "For Brazil and Mexico, the extra added
  prefix of the phone number may be modified by the Cloud API", and that the number may not match
  the `wa_id`. [S6] **Not verified:** the `521...` versus `52...` (Mexico) and `549...` versus
  `54...` (Argentina) behaviour, and a send to the test number failing with error 131030 until the
  other format is used. Developers report it; the pages read do not confirm it. Test it with the
  first real message and normalize numbers before comparing them (the ownership check of F6).
- **Tunnel URL (operational note, not from Meta's docs).** A free HTTPS tunnel usually gets a new
  URL on every restart; update the Callback URL in the dashboard each time.
- **Field subscription.** The webhook must be subscribed to the `messages` field. [S2, "Fields"]
- **Expired token (operational note).** Sending fails (error 190 [S7]) while webhooks keep
  arriving, so it looks like "the bot does not answer".
- **Dev mode.** "some webhooks will not be sent if your app is in Dev mode". [S2]

## 9. Debugging "the reply never arrives"

In this order:

1. Did the webhook arrive? (tunnel up, Callback URL current, `messages` subscribed, app Live)
2. Did the signature pass? (raw body, App Secret, `sha256=` prefix)
3. Was it a duplicate `wamid`, or a status update? (neither is answered)
4. Was the LLM called, and what did it return?
5. What did the Graph API answer to the send? (error code, token, 24-hour window, recipient)

## Sources

All pages are official (Meta for Developers), consulted on **2026-11-23**.

| Key | URL |
|---|---|
| S1 | https://developers.facebook.com/docs/whatsapp/cloud-api/get-started |
| S2 | https://developers.facebook.com/docs/whatsapp/cloud-api/guides/set-up-webhooks |
| S3 | https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint |
| S4 | https://developers.facebook.com/docs/graph-api/webhooks/getting-started |
| S5 | https://developers.facebook.com/docs/whatsapp/cloud-api/webhooks/reference/messages |
| S6 | https://developers.facebook.com/docs/whatsapp/cloud-api/guides/send-messages (also https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages) |
| S6a | https://developers.facebook.com/docs/whatsapp/cloud-api/reference/messages |
| S7 | https://developers.facebook.com/docs/whatsapp/cloud-api/support/error-codes (also https://developers.facebook.com/documentation/business-messaging/whatsapp/support/error-codes) |
| S8 | https://developers.facebook.com/documentation/business-messaging/whatsapp/access-tokens |
| S9 | https://developers.facebook.com/documentation/business-messaging/whatsapp/business-phone-numbers/phone-numbers |
| S10 | https://developers.facebook.com/docs/graph-api/changelog |
| S11 | https://developers.facebook.com/docs/development/create-an-app/app-dashboard/basic-settings |
| S12 | https://developers.facebook.com/documentation/development/create-an-app/whatsapp-use-case |

## Not verified (open items)

1. Number of recipients allowed on the test number, and how they are verified.
2. Exact lifetime of the temporary access token.
3. Error 131030 and the Mexico (`521`/`52`) and Argentina (`549`/`54`) number formats.
4. Escaped Unicode or lowercase hex in the signed payload; constant-time comparison.
5. A maximum response time for the webhook endpoint.
