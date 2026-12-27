![Triage Desk — AI support inbox](banner.png)

<p align="center">
  <a href="https://github.com/hamza3055/laravel-triage-desk/actions/workflows/checks.yml"><img src="https://github.com/hamza3055/laravel-triage-desk/actions/workflows/checks.yml/badge.svg?branch=Main" alt="Triage Desk GitHub Actions status"></a>
  <img src="https://img.shields.io/badge/Laravel%2013-142c46?style=flat-square&logo=laravel&logoColor=FF6459" alt="Laravel 13">
  <img src="https://img.shields.io/badge/OpenAI%20API-142c46?style=flat-square&logo=openai&logoColor=64F6CE" alt="OpenAI API">
  <img src="https://img.shields.io/badge/Redis-142c46?style=flat-square&logo=redis&logoColor=FF6057" alt="Redis">
  <img src="https://img.shields.io/badge/MySQL-142c46?style=flat-square&logo=mysql&logoColor=8FD5FF" alt="MySQL">
  <img src="https://img.shields.io/badge/Docker-142c46?style=flat-square&logo=docker&logoColor=55BAFF" alt="Docker">
</p>

Route support tickets with Laravel and Redis. Reviewers can accept or change the suggested category, and MySQL keeps both the suggestion and the final decision.

<p align="center">
  <a href="https://hamza3055.github.io/laravel-triage-desk/"><img src="live-demo.svg" alt="Open the Triage Desk live demo" width="146"></a>
</p>

<p align="center"><a href="#try-a-ticket">Docker setup</a> &nbsp; · &nbsp; <a href="#switch-to-openai">OpenAI setup</a> &nbsp; · &nbsp; <a href="#how-it-works">Architecture</a> &nbsp; · &nbsp; <a href="#connect-another-client">API</a> &nbsp; · &nbsp; <a href="LICENSE">MIT license</a></p>

[![Animated walkthrough showing how to select a billing example, send it for triage and save the suggested category](walkthrough.gif)](https://hamza3055.github.io/laravel-triage-desk/)

The browser demo simulates the queue with local rules. Try **Billing → Send for triage → Save decision**, or override the category first. Ticket text stays in the tab. Reset or reload to restore the sample inbox. No login, installation or API key required.

## Try a ticket

You need Docker with Compose v2.20+, a POSIX shell and OpenSSL. On Windows, use WSL with Docker integration.

```sh
git clone https://github.com/hamza3055/laravel-triage-desk.git
cd laravel-triage-desk
sh start.sh
```

1. Open [localhost:8080](http://127.0.0.1:8080). Copy the **DESK_TOKEN** value from the generated local `.env` file into the unlock form.
2. Choose **Billing** and **Send for triage**. A Redis worker picks up the ticket. The inbox refreshes while work is pending.
3. Change the suggestion to **other** and save. Select **Reviewed** to compare the original suggestion with your decision.

Demo mode uses deterministic keywords. It never calls a model. Try submitting your own text to see where simple rules break down.

## Switch to OpenAI

Edit these entries in your local `.env` and rerun `sh start.sh`. Keep the generated database password and desk token unchanged.

```dotenv
TRIAGE_MODE=openai
OPENAI_MODEL=gpt-4.1-mini
OPENAI_API_KEY=replace_with_your_own_key
```

**Live mode sends new ticket text to OpenAI and can incur charges.** Start with synthetic messages. The worker requests a strict JSON category via the [Responses API](https://developers.openai.com/api/docs/guides/structured-outputs) with `store: false`. Only the worker gets the API key. Use a model with Structured Outputs support. Switch back to `demo` and remove the key to disable new live requests. Each queued ticket retains its original mode.

## How it works

```mermaid
flowchart LR
    A[Inbox or API] --> B[Laravel 13]
    B --> C[(MySQL 8.4)]
    B -->|Ticket ID| D[Redis queue]
    D --> E[Worker]
    E --> F{Cached label?}
    F -->|Miss| G[Demo rules or OpenAI]
    G --> C
    F -->|Hit| C
    C --> B
```

- **[Request handling](routes.php)** validates input, limits submissions to 30 per minute per desk and uses an ID cursor for pages of 20. The database indexes state and ID.
- **[Worker](SuggestCategory.php)** updates only queued rows. Reviewers can decide immediately, even while the worker is running. The first saved decision wins.
- **[Cache](AiMemo.php)** rechecks Redis after acquiring a lock. Identical messages in the same mode and model can reuse a label for ten minutes. Bump the prompt version when changing instructions.
- **[Classifier](TicketCategory.php)** accepts billing, account, technical or other. Refusals, invalid outputs and provider errors go to manual review after two attempts. A retry can incur a second API charge.

## Connect another client

Send `Authorization: Bearer <DESK_TOKEN>` and `Accept: application/json`. Use JSON request bodies. Keep the token out of URLs.

| Method | Path | Body or behavior |
| --- | --- | --- |
| POST | `/tickets` | `{"body":"I cannot sign in"}` → 202 with an ID |
| GET | `/tickets?state=review` | Optional state filter. Pass the returned `next` as `before` for older tickets. |
| PATCH | `/tickets/1` | `{"category":"account"}` → 200, or 409 if unavailable or already decided |
| GET | `/health` | Unauthenticated web process check |

## Run the checks

```sh
docker compose exec -T web php check.php
python3 smoke.py
```

The first command fakes model responses, including refusals and rate limits. The second uses Python 3 and a running demo stack to create one synthetic ticket and verify authentication, queue processing, validation, a human override and duplicate decision protection.

## Operations and boundaries

- Run `docker compose ps` and `docker compose logs --tail 30 worker` to diagnose a stalled queue. You can manually review pending tickets even if the worker stops.
- Set `DESK_PORT=8090` in `.env` if 8080 is occupied. Run `docker compose down` to stop. Named volumes retain tickets and queue data.
- This is a **single shared local inbox**. Ticket bodies are stored in MySQL. Keep `.env` private. The PHP development server binds to loopback through Docker. Do not expose it directly to the internet.
- For a hosted service, add individual identities, authorization, TLS, migrations, retention controls and reliable dispatch using a transactional outbox. The current write and enqueue steps are separate, so a crash between them can leave a ticket queued.

## Contributing

Try a new ticket type or a failure case. Include a synthetic reproduction and the expected category in issues. Please omit customer text, credentials and logs containing private data.

## License

[MIT](LICENSE) © 2026 Hamza Waheed Khatana
