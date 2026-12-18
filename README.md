# Knowledge Base Portal

[![CI](https://github.com/CamiDev88/knowledge-base-portal/actions/workflows/ci.yml/badge.svg)](https://github.com/CamiDev88/knowledge-base-portal/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A multi-tenant Laravel portal for asking questions about your own documents. Teams upload PDFs into an isolated workspace, and the answers come back with citations pointing at the exact source page.

The portal owns people, tenants and permissions. It owns no AI: every embedding, search and answer comes from the [RAG Document API](https://github.com/CamiDev88/rag-document-api), reached through a single gateway whose DTOs are **generated from that service's OpenAPI contract**.

One command brings up the whole system, this portal and that service together. Nothing but Docker is needed — not PHP, not Composer, not Node.

## Features

- **Workspaces as tenants.** Every document and every upstream call is scoped to one workspace; nothing crosses between them.
- **Four roles per workspace** — owner, admin, member, viewer — enforced by Laravel policies rather than scattered checks.
- **PDF upload with live status.** Ingestion happens upstream, so documents move through `pending → ready` / `failed`. A queued watcher follows that upstream and pushes each change to every open page over a private WebSocket channel — nobody waits on a page load to find out.
- **Real-time updates authorised by the same policy as the page.** The workspace channel is private, and subscribing to it is the same privilege as opening the workspace.
- **Conversations, not isolated questions.** A follow-up can say "and why does that matter?": the portal sends the preceding turns and the RAG API resolves the question against them before retrieving. Every answer is stored next to the exact sources it was grounded in, and next to what the question was understood to mean, so both can still be checked months later.
- **Monthly usage quotas** on the one operation that costs money upstream, checked before anything is sent — an over-quota question spends nothing.
- **An append-only audit log** of who did what, written by a listener on a domain event, and readable by admins and owners.
- **Contract-first integration.** The RAG API's OpenAPI document is vendored into this repo and the PHP DTOs are generated from it. CI fails if the two drift apart.
- **A gateway with one real implementation and one fake.** The fake is a working in-memory service, not a mock, so the test suite exercises genuine tenant isolation.
- **No AI calls in CI.** The whole suite runs on in-memory SQLite against the fake gateway: no API key, no database service, no network.
- **The whole system in one command.** `docker-compose.stack.yml` builds and runs the RAG Document API alongside the portal — two repositories, one network, no registry account, no API key, nothing on the host. See [Running the whole system](#running-the-whole-system).

## Architecture

The portal depends on exactly one port, `RagGateway`. Controllers never speak HTTP, and actions never see a status code.

```mermaid
flowchart TB
    subgraph portal["Knowledge Base Portal (Laravel)"]
        direction TB
        Controllers["Controllers + Form Requests<br/>HTTP in, redirects out"]
        Policies["Policies<br/>WorkspacePolicy · DocumentPolicy"]
        Actions["Actions<br/>CreateWorkspace · UploadDocument<br/>SyncWorkspaceDocuments · AskQuestion<br/>member + quota actions"]
        Thread["Conversation<br/>the turns a follow-up is read against"]
        Quota["QuotaUsage<br/>checked before spending"]
        Event["WorkspaceActivity event<br/>↓<br/>RecordAuditEvent listener"]
        Watcher["WatchDocumentIngestion<br/>queued, self-rescheduling"]
        Broadcast["DocumentIngestionUpdated<br/>↓<br/>private-workspaces.{id}"]
        Gateway["RagGateway (port)"]
        Http["HttpRagGateway"]
        Fake["FakeRagGateway<br/>(tests + CI)"]
        DB[("PostgreSQL<br/>users · workspaces · memberships<br/>documents · conversations · questions<br/>audit_events")]
    end

    Rag["RAG Document API<br/>X-API-Key + X-Workspace-Id"]
    Contract[/"contract/rag-openapi.json<br/>↓ generates ↓<br/>App\Rag\Contract DTOs"/]
    Browser["Browser<br/>Echo over WebSocket"]

    Controllers --> Policies
    Controllers --> Actions
    Actions --> Quota
    Actions --> Thread
    Thread -.history travels with the question.-> Gateway
    Actions --> Gateway
    Actions --> Event
    Actions --> Watcher
    Event --> DB
    Actions --> DB
    Watcher --> Gateway
    Actions --> Broadcast
    Watcher -.via the sync action.-> Broadcast
    Broadcast --> Reverb["Reverb"]
    Reverb --> Browser
    Policies -.authorises the channel.-> Browser
    Gateway -.implemented by.-> Http
    Gateway -.implemented by.-> Fake
    Http --> Rag
    Contract -.types.-> Http
```

- **`app/Actions/`** — one class per operation, each doing a single thing.
- **`app/Policies/`** — every authorization rule, derived from the caller's role in the workspace.
- **`app/Rag/`** — the gateway port, its HTTP adapter, the in-memory double, and the exception hierarchy that hides transport details from callers.
- **`app/Rag/Contract/`** — **generated**. Do not edit; run the generator.
- **`app/Enums/`** — `WorkspaceRole`, including the role hierarchy the policies read.
- **`app/Jobs/`** — the ingestion watcher, the only part of the portal that waits on the RAG API without a person waiting with it.
- **`routes/channels.php`** — channel authorisation, deferred to `WorkspacePolicy` so the WebSocket and the HTTP side cannot disagree.

## Tech stack

PHP 8.4 · Laravel 13 · PostgreSQL 17 · Laravel Reverb · Blade + Tailwind (Laravel Breeze) · Laravel Echo · PHPUnit · Pint · PHPStan/Larastan (level 8) · nginx + php-fpm · Docker · GitHub Actions.

## Quickstart

Requires Docker, Docker Compose and git. Nothing else — no PHP, no Composer, no
Node, no registry account, no API key. Clone this repository and the
[RAG Document API](https://github.com/CamiDev88/rag-document-api) next to each
other, and the combined stack builds and runs both:

```bash
git clone https://github.com/CamiDev88/rag-document-api
git clone https://github.com/CamiDev88/knowledge-base-portal
cd knowledge-base-portal
cp .env.example .env
docker compose -f docker-compose.yml -f docker-compose.stack.yml up -d --build
open http://localhost:8080
```

That is the whole system, and it needs no API key and no account anywhere: the models default to a built-in stand-in.

### The two compose files

This repository has two, and which ones you pass decides what comes up. There is no third mode and no hidden default.

| Command | What it starts | When |
|---|---|---|
| `docker compose -f docker-compose.yml -f docker-compose.stack.yml up -d --build` | **Everything**: the portal's five services plus the RAG Document API and its pgvector database — seven in all, built from the two clones | Trying the project out, or working on both services |
| `docker compose up -d --build` | **The portal only**: Postgres, nginx, the application, a queue worker and the Reverb WebSocket server | You already have a RAG Document API running elsewhere, named by `RAG_API_URL` |

Either way the portal is on `8080` and the WebSocket on `8081`; the combined stack adds the API on `8000`.

`docker-compose.stack.yml` is an **override**, not a second stack: it adds the upstream service and repoints the portal at it, while the five portal services keep the single definition they have in `docker-compose.yml`. That is why both `-f` flags are needed **every time** — including for `down`, `logs` and `ps`, since Compose only knows about the services in the files you hand it. [Running the whole system](#running-the-whole-system) has the rest.

Register an account, create a workspace, and upload a PDF. Processing happens upstream, so the document appears as **Pending** — then turns **Ready** with its page count, by itself, without touching the page: a queued watcher follows the ingestion and pushes each change to every member looking at that workspace. The **Refresh status** button asks immediately rather than waiting, and reports upstream failures instead of staying quiet about them.

Once a document is ready, open **Conversations** and ask something. Then ask a follow-up in the same thread — *"and why does that matter?"* — and watch it answer about what you were just discussing. The thread shows what the question was understood as, which is the whole mechanism in one line. See [How conversations work](#how-conversations-work).

In portal-only mode, `RAG_API_URL` defaults to `http://host.docker.internal:8000`, which reaches the RAG API when it runs in its own compose project on the same machine; if that service has an `API_KEY` set, put the same value in `RAG_API_KEY`. The combined stack sets both for you.

Nothing needs to be installed or run on your machine beyond Docker — no PHP, no
Composer, no Node. `docker compose up -d --build` builds the front-end assets,
installs dependencies, runs the migrations and starts serving.

### Front-end assets

Tailwind and Vite run in the `assets` build stage (`node:22-alpine`), so the
compiled CSS and JS are baked into the `app` image. **Never run `npm` on the
host**; after editing anything under `resources/`, rebuild:

```bash
docker compose up -d --build app
```

nginx picks the new assets up on its own, and here is why that works. Vite emits
content-hashed filenames (`app-BtLUf-Q1.css`) plus a `manifest.json`, and
Blade's `@vite` directive reads that manifest to write the `<link>` and
`<script>` tags — so **the filename in the HTML is only valid for the build that
produced it**. Giving nginx its own copy of `public/` is the obvious design and
it breaks the moment one image is rebuilt without the other: the app renders a
manifest naming files the web server does not have, every stylesheet 404s, and
the page loads correctly but completely unstyled.

So there is only one copy at runtime. The `app` container publishes its
`public/` into the shared `portal_public` volume when it starts — before
php-fpm accepts connections, so a page can never render ahead of the assets it
references — and the `web` container mounts that volume read-only as its
document root. Whatever `app` image is running defines what nginx serves.

One more thing has to hold for that to work, and it is easy to miss: `--build
app` does not rebuild `web`, so the new app container comes up at a new address
behind an nginx that was never restarted. nginx caches a literal upstream name
for the life of the process, which would leave every page returning 502 until
the web container was restarted too. It therefore resolves `app` through
Docker's DNS on a short TTL instead, and follows it.

### Keeping people logged in across restarts

With `APP_KEY` empty, the container generates an ephemeral one at startup and every restart logs everyone out. Generate a stable key once and put it in `.env`:

```bash
docker compose run --rm tools php artisan key:generate --show
```

## Running the whole system

`docker-compose.stack.yml` adds the upstream service to the portal's own
compose project, so one command brings up both and they find each other by
service name:

```bash
docker compose -f docker-compose.yml -f docker-compose.stack.yml up -d --build
```

```mermaid
flowchart LR
    Browser["Browser<br/>pages + WebSocket"]

    subgraph stack["One compose project, one network"]
        subgraph portalside["Knowledge Base Portal — this repository, built here"]
            Web["web<br/>nginx :8080"]
            App["app<br/>php-fpm"]
            Queue["queue<br/>queue:work"]
            Reverb["reverb<br/>WebSocket :8081"]
            Db[("db<br/>PostgreSQL 17")]
        end
        subgraph ragside["RAG Document API — built from the clone beside this one"]
            RagApi["rag-api<br/>FastAPI :8000"]
            RagDb[("rag-db<br/>PostgreSQL + pgvector")]
            Ollama["ollama<br/>optional profile"]
        end
    end

    Browser -->|HTTP| Web
    Browser -->|WebSocket| Reverb
    Web -->|FastCGI| App
    App --> Db
    Queue --> Db
    App -->|"X-API-Key + X-Workspace-Id"| RagApi
    Queue -->|follows ingestion| RagApi
    App -->|publishes events| Reverb
    Queue -->|publishes events| Reverb
    RagApi --> RagDb
    RagApi -.embeddings.-> Ollama
    RagApi -.chat.-> Cloud["Any LiteLLM provider"]
```

Seven services, two databases, one network. The portal's Postgres and the
upstream pgvector database are separate on purpose: the portal owns people,
tenants and permissions, the RAG API owns documents and vectors, and neither
reads the other's tables. The only thing crossing between them is an HTTP call
carrying a workspace id and an API key.

Pass both `-f` flags to every command, as [above](#the-two-compose-files): with
only the first, `docker compose logs rag-api` reports no such service, and
`down` leaves the upstream containers running.

### What the default stack answers with

`RAG_LLM_PROVIDER` and `RAG_EMBEDDING_PROVIDER` default to `fake`, a
deterministic stand-in inside the RAG API. That is what makes the first run a
single step with no account anywhere, and it exercises every part of this
portal for real — upload, ingestion, live status, conversations, citations,
quotas, the audit log. What it does not do is understand anything: the answers
are generated text, and they look like it. The plumbing is real; the
intelligence arrives with a model.

One visible consequence: on the stand-in, a follow-up shows no *"Understood
as …"* line. That line is the follow-up rewritten to stand on its own, and a
stand-in cannot rewrite a question — it echoes its prompt, which the RAG API
discards rather than retrieve against. Configure a real model and the line
appears.

### Pointing it at a real model

Real answers at no cost need a chat model with a free tier plus local
embeddings — Groq has no embeddings endpoint, which is the gap the optional
`ollama` service fills:

```bash
# .env
RAG_LLM_PROVIDER=litellm
RAG_LLM_MODEL=groq/openai/gpt-oss-120b
RAG_LLM_API_KEY=gsk_...
RAG_EMBEDDING_PROVIDER=litellm
RAG_EMBEDDING_MODEL=ollama/nomic-embed-text
RAG_EMBEDDING_API_BASE=http://ollama:11434
RAG_EMBEDDING_DIMENSIONS=768
```

```bash
docker compose -f docker-compose.yml -f docker-compose.stack.yml \
  --profile local-models up -d
docker compose -f docker-compose.yml -f docker-compose.stack.yml \
  exec ollama ollama pull nomic-embed-text
```

`RAG_EMBEDDING_DIMENSIONS` sizes a fixed-width vector column upstream. Set it
before the first upload: changing it afterwards needs a migration there and
every document re-ingested.

### Two notes on ports and keys

**Port 8000.** The upstream repository's own compose project publishes it too,
so running both at once needs `RAG_API_PORT` set to something else. The API is
published at all because it is worth looking at directly — its interactive docs
are at http://localhost:8000/docs.

**One key, both sides.** `RAG_API_KEY` is sent by the portal as `X-API-Key` and
required by the API, and the stack file hands the same value to both, so they
cannot drift apart. Empty on both — the default — disables upstream auth, which
is what makes a local run a single step. Set it to anything and both sides
follow.

### Why it builds the upstream service instead of pulling it

That repository's CI publishes its image to GHCR, and running that image here
would save the build. The stack builds from source anyway, because pulling
would put a registry between a clone and a working system: the image has to
have been pushed, the package has to be public, and `docker compose up` would
then quietly keep running whatever tag it already had locally. A clone of both
repositories needs none of that to be true.

The cost is one more clone and a first build of a couple of minutes. If your
clones are not siblings, point `RAG_API_CONTEXT` at the upstream one:

```bash
RAG_API_CONTEXT=/path/to/rag-document-api \
  docker compose -f docker-compose.yml -f docker-compose.stack.yml up -d --build
```

## Configuration

Everything is environment variables; see `.env.example`. Nothing secret is ever committed.

| Variable | Purpose |
|---|---|
| `RAG_API_URL` | Base URL of the RAG Document API. |
| `RAG_API_KEY` | Sent as `X-API-Key` on every upstream call. Must match the RAG API's `API_KEY`. |
| `RAG_DRIVER` | `http` for the real service, `fake` for the in-memory double. |
| `RAG_TIMEOUT` / `RAG_UPLOAD_TIMEOUT` / `RAG_ASK_TIMEOUT` | Per-operation budgets, in seconds. Asking runs retrieval plus an LLM call upstream, so it gets the longest. |
| `DB_*` | Postgres connection; the defaults match the `db` service. |
| `PORTAL_MONTHLY_QUESTION_LIMIT` | Default questions per workspace per calendar month. An owner can override it per workspace. |
| `APP_KEY` | Laravel's encryption key. See above. |
| `BROADCAST_CONNECTION` | `reverb` for live updates, `log` to switch them off (the portal then refreshes pending documents on page load). |
| `REVERB_APP_ID` / `REVERB_APP_KEY` / `REVERB_APP_SECRET` | This installation's identity to its own WebSocket server. Only the key reaches the browser. |
| `REVERB_SERVER_PORT` | The port Reverb binds, and the one published to the host. One variable drives both. |
| `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | How **PHP** reaches Reverb to publish an event — the compose service name. |
| `REVERB_PUBLIC_HOST` / `REVERB_PUBLIC_PORT` / `REVERB_PUBLIC_SCHEME` | How the **browser** reaches Reverb. Defaults to the values above, which is right only when both sides share an address — in Docker they do not. |
| `QUEUE_CONNECTION` | `database` by default, so the queue needs no extra service. |

The combined stack reads a further block of `RAG_`-prefixed variables from the same file — they configure the upstream service rather than the portal, and `RAG_API_CONTEXT` and `RAG_API_PORT` say where its source lives and which host port it answers on. `.env.example` documents each one; plain `docker compose up` ignores all of them.

## How live updates work

Ingestion finishes inside the RAG API minutes after the upload, and that service calls nobody back. Something has to ask it. Before this, that something was the person's own page load, which put an upstream round trip — and its timeout — in front of a render.

Now `UploadDocument` queues `WatchDocumentIngestion`, and the waiting happens in a worker:

1. The job syncs the workspace against the RAG API and reschedules itself, backing off from five seconds to five minutes over about eighteen minutes. `ShouldBeUnique` holds its lock across those releases, so a second upload does not start a second watcher — each poll syncs the whole workspace anyway.
2. `SyncWorkspaceDocuments` dispatches `DocumentIngestionUpdated` for every row whose displayed state actually changed. Detecting a change and announcing it belong together, so a manual refresh or a page load informs everyone else for free.
3. The event broadcasts on `private-workspaces.{id}`, authorised in `routes/channels.php` by the same `WorkspacePolicy` that guards the page.
4. `resources/js/document-updates.js` replaces the row.

Two decisions worth explaining:

**The payload carries the row already rendered by Blade.** The alternative — sending fields and rebuilding the row in JavaScript — means the same markup exists twice, and the copies drift the first time a badge changes. One partial, `workspaces/partials/document-row.blade.php`, renders both the page and the broadcast, so a live update looks exactly like a reload.

**The connection details are rendered into the page, not compiled into the bundle.** Vite would happily inline `VITE_*` variables, but the assets are built in a container that has no `.env`, and an image with a hostname compiled into it cannot be deployed anywhere else without rebuilding. `App\Support\BroadcastingSettings` hands the browser what it needs per request, and only the public app key — the secret stays in PHP.

**If any of this is unavailable** — the queue worker stopped, the browser blocked the WebSocket, broadcasting turned off entirely — the workspace page still refreshes pending documents when it loads. The feature degrades to the previous behaviour instead of going stale.

## How conversations work

The RAG API is stateless: it answers each request on its own and stores no
conversations. That is deliberate — it stays horizontally scalable, and
conversation state belongs to the component that already knows who the user is
and which tenant they are in, which is this portal. It is not the same thing as
being unable to hold a conversation.

So the thread lives here, and asking a follow-up sends it along:

1. `AskQuestion` loads the last six turns of the conversation and sends them
   with the new question.
2. The RAG API rewrites the question into a self-contained one — *"and why does
   that matter?"* becomes *"why do the fundamental attributes of a modern
   database matter?"* — and retrieves on **that**. This is the step that makes
   it work at all: retrieval is a similarity search over document text, and a
   question made of pronouns is not similar to anything. Without it the model
   answers confidently from whichever passage happened to rank first, with
   citations, which is the worst way to be wrong.
3. The resolved question comes back alongside the answer and is stored on the
   turn. The thread shows it as *"Understood as …"*, so a conversation read
   months later still says what each follow-up was taken to mean.

Opening a thread is part of asking rather than its own operation: a question
that never reaches the service — over quota, or an upstream failure — must not
leave an empty conversation behind. The turns people typed are what travel
upstream, never the service's rewrites of them, so a drifting rewrite cannot
compound across a thread.

A thread's URL is scoped to its workspace (`Route::scopeBindings()`), so one
workspace's URL cannot reach another's conversation even for someone who
belongs to both.

## Roles and permissions

Roles are hierarchical, and the mapping to abilities lives in the policies.

| | Viewer | Member | Admin | Owner |
|---|:-:|:-:|:-:|:-:|
| See the workspace, its documents and members | ✅ | ✅ | ✅ | ✅ |
| Refresh ingestion status | ✅ | ✅ | ✅ | ✅ |
| Ask questions and read the conversations | ✅ | ✅ | ✅ | ✅ |
| Upload documents | — | ✅ | ✅ | ✅ |
| Add, re-role and remove members | — | — | ✅ | ✅ |
| Read the audit log | — | — | ✅ | ✅ |
| Manage other admins | — | — | — | ✅ |
| Change the monthly quota | — | — | — | ✅ |
| Delete the workspace | — | — | — | ✅ |

Asking is a read of what the workspace already knows, so viewers may do it — what bounds asking is the quota, not the role. Raising that quota spends more money upstream, which is why it stays with the owner.

Two rules exist to stop a workspace from being taken over or orphaned: an admin cannot manage another admin or the owner, and the owner cannot remove themselves. Ownership is never offered in the member form — it comes from creating the workspace.

## The generated contract

The portal never hand-writes the shape of another service's payloads. `contract/rag-openapi.json` is a vendored copy of the RAG API's OpenAPI document, and the DTOs in `app/Rag/Contract/` are generated from it:

```bash
composer contract                                  # regenerate
php scripts/generate-contract-dtos.php --check      # fail if out of date
```

The check runs both in CI and as part of the test suite, so a contract change that nobody regenerated cannot reach `main`. To adopt a new version of the upstream API, copy its `openapi.json` over `contract/rag-openapi.json`, regenerate, and let the type errors show you what changed.

If the service moves ahead of the committed contract anyway — a new document status, say — the gateway raises a `RagContractException` naming the endpoint and the file to regenerate, instead of letting a raw `ValueError` escape as a 500.

## Testing

```bash
docker compose run --rm --build tools                     # contract + Pint + PHPStan + tests
docker compose run --rm --build tools php artisan test    # just the tests
```

**Keep the `--build`.** The toolbox image holds a copy of the source, and
without it Compose reuses whatever image it built last — which silently runs an
old test suite and reports it as green. A passing run with a stale image proves
nothing about the code in front of you.

With PHP installed locally, `composer check` runs the same four gates.

The suite needs no database service, no `.env` and no API key: it runs on in-memory SQLite with `RAG_DRIVER=fake`. Coverage includes the HTTP adapter itself — every header, path and error branch is exercised against a faked transport, including the two different shapes the RAG API uses for a 422.

Two choices in `phpunit.xml` are deliberate and worth knowing before changing them:

- **The suite broadcasts through Reverb's driver, not the null one.** The null broadcaster authorises every channel without ever consulting a policy, so a channel test against it passes whatever the rules say. Nothing reaches a network: authorisation responses are signed locally, and broadcasts are queued jobs the suite never runs.
- **Queued jobs are queued, not run inline.** `QUEUE_CONNECTION=sync` would put the ingestion watcher's upstream call back inside the upload request — exactly what moving it to a worker removed — and the suite would stop testing the thing it claims to.

## Project structure

```
app/
├── Actions/            one class per operation (workspaces, documents, questions)
├── Casts/              Citations — JSON in the column, contract DTOs in PHP
├── Enums/              WorkspaceRole hierarchy, AuditAction
├── Events/             WorkspaceActivity (audited) · DocumentIngestionUpdated (broadcast)
├── Exceptions/         QuotaExceededException
├── Http/
│   ├── Controllers/    thin: delegate and redirect
│   └── Requests/       authorization + validation (authorize() runs first)
├── Jobs/               WatchDocumentIngestion — polls upstream off the request
├── Listeners/          RecordAuditEvent
├── Models/             User, Workspace, WorkspaceMembership, Document,
│                       Conversation, Question, AuditEvent
├── Policies/           all authorization rules
├── Providers/          RagServiceProvider binds the port to an adapter
├── Support/            QuotaUsage, BroadcastingSettings
└── Rag/
    ├── Contract/       GENERATED from contract/rag-openapi.json
    ├── Exceptions/     RagException and its subclasses
    ├── RagGateway.php  the port
    ├── HttpRagGateway.php
    └── FakeRagGateway.php
contract/               vendored upstream OpenAPI document
docker/                 nginx, php.ini, entrypoint
resources/js/           echo.js (connects) · document-updates.js (places rows)
routes/channels.php     channel authorization, deferred to WorkspacePolicy
scripts/                the DTO generator
```

## Troubleshooting

The entrypoint announces what it did on every boot, so start there:

```bash
docker compose logs app | grep '\[entrypoint\]'
```

**`additional privileges requested: pass "--allow=fs.read=.."`** when starting
the combined stack. This reads like a permissions problem and is not one: the
upstream clone is not where the stack expects it. Docker reports a build
context it cannot resolve *outside* the project directory this way, while the
same mistake inside it says `path not found` plainly. Clone the repository next
to this one, or point `RAG_API_CONTEXT` at it — granting the privilege will not
conjure a missing directory.

```bash
ls ../rag-document-api/Dockerfile      # this is what the stack builds
```

**Every page returns 502.** nginx could not reach php-fpm, and nearly always
the reason is that the app container is still starting: it publishes the
assets, runs the migrations and warms the caches *before* php-fpm accepts a
connection, which takes tens of seconds on a cold start. Watch it finish:

```bash
docker compose ps app                 # sits at "health: starting"
docker compose logs app | tail -3     # "[entrypoint] Ready." is the line to wait for
```

If it reports healthy and pages still 502, look at the address nginx is
dialling:

```bash
docker compose logs web | grep 'connect() failed' | tail -2
```

It should be the app container's current address. The web server resolves that
name through Docker's DNS every ten seconds rather than once at startup — see
`docker/nginx/default.conf` — so it follows the app container when a rebuild
gives it a new address. An nginx stuck on an address nobody answers on is that
mechanism failing, not a missing restart.

**The page loads but has no styles.** The browser got a 404 for the stylesheet.
Confirm it, then rebuild:

```bash
curl -s http://localhost:8080/login | grep -o '/build/assets/[^"]*\.css'
curl -o /dev/null -w '%{http_code}\n' http://localhost:8080/build/assets/<that-file>
docker compose up -d --build app
```

A 404 means no container holds that file — usually the image was built without
the `assets` stage, which the entrypoint warns about (`public/build/manifest.json
is missing`). It is not caused by a stale browser cache: the filename changes
with its contents, so a hard refresh is never the fix.

**`[entrypoint] ERROR: /srv/public is not writable`.** The shared asset volume
was created owned by another user, so the app cannot publish into it. Recreate
just that volume — this leaves the database untouched:

```bash
docker compose stop app web
docker volume rm knowledge-base-portal_portal_public
docker compose up -d
```

**Statuses do not update by themselves.** Work through the chain, which logs at
every step:

```bash
docker compose logs queue      # is the watcher polling, or is the worker down?
docker compose logs reverb     # is the WebSocket server up?
docker compose logs app        # did publishing an event fail?
```

The two mistakes that actually happen:

- *`Pusher error: cURL error 7: Failed to connect`* in the `queue` or `app` log
  means `REVERB_HOST` points somewhere PHP cannot reach. Inside Docker it must
  be the compose service name, `reverb` — not `localhost`, which is the
  container itself. The browser's address is `REVERB_PUBLIC_HOST`, separately.
- Nothing in any log, and the browser console says broadcasting is not
  configured, means `BROADCAST_CONNECTION` is not `reverb`.

To watch the channel directly, without a browser:

```bash
docker compose logs reverb --follow
```

**A container runs its own copy of the source**, baked in when the image was
built — not your working tree. That catches you three ways:

```bash
# Formatting: Pint fixes the image's copy and the fix is lost. Mount the tree.
docker compose run --rm -v "$PWD":/work tools vendor/bin/pint /work --config /work/pint.json

# Migrations: `exec app php artisan migrate` runs the image's migrations, so a
# migration you just wrote or edited needs a rebuild first.
docker compose up -d --build app

# Tests: see the --build note under Testing.
```

**Application logs** go to both `storage/logs/laravel.log` and the container's
stderr, so `docker compose logs app` shows everything the app records. The
queue worker and the WebSocket server log the same way, each under its own
service name. The test suite writes to its own channel and never pollutes the
file a human reads.

## Known limitations

- **Documents cannot be deleted.** The RAG API exposes no delete endpoint, so the portal does not pretend to offer one; deleting a workspace removes the portal's records while the upstream documents remain.
- **A document name from upstream can arrive truncated.** The RAG API keeps a filename in a wider column than this one and bounds its length nowhere, so a document uploaded straight into a workspace through that service — rather than through this portal, which validates the name — may carry one the portal cannot store. It is cut to 255 characters on import; letting the write fail instead would abort the sync itself, and one such document would stop the whole workspace's statuses from ever refreshing.
- **Members must already have an account.** There is no invitation email yet, so a person has to register before they can be added to a workspace.
- **Status is polled upstream, not pushed from it.** The RAG API has no callback, so the portal asks it on a schedule from a background worker and pushes what it learns to the browser. The gap between ingestion finishing and the portal noticing is therefore up to one poll interval, which grows to five minutes while a document takes long. A webhook from the RAG API would close it without changing anything else here — `DocumentIngestionUpdated` is already the seam.
- **One Reverb node, no scaling.** Reverb holds its connections in memory, so running more than one instance needs the Redis scaling option it ships with. For a single container this is the simpler and honest configuration.
- **Deleting your own account** while owning a workspace leaves that workspace without an owner. Ownership transfer is not implemented.
- **A follow-up costs an extra model call.** Resolving it against the conversation is itself a call upstream, on a short prompt. The quota counts questions rather than calls, so a thread of follow-ups spends more than the meter suggests.
- **The rewrite is only as good as the model doing it.** A question resolved badly retrieves the wrong passages and the answer follows from them, which is why the portal shows what the question was understood as rather than hiding it. The RAG API discards an implausible rewrite and falls back to the words as typed.
- **A thread is rendered whole.** There is no pagination inside a conversation, because a thread read out of order is not a thread. A workspace that spends its whole monthly allowance on one conversation would render a very long page; the quota is the only thing bounding it.
- **A conversation carries six turns.** Older ones drop out, so a reference back to the very start of a long thread may not resolve. Summarising the earlier turns instead would cost another call per question.
- **The quota check is read-then-write, and the gap is the whole upstream call.** Concurrent questions all count the same usage, pass the same check, and all reach the RAG API — so the overrun is bounded by concurrency, not by a single instant. Closing it properly means reserving the slot before the call (insert a placeholder row, then fill or release it), which trades the race for transient half-written rows; that trade is worth making in a system that bills real money, and is not made here.

## Roadmap

- [x] Real-time ingestion notifications over Laravel Reverb, on a private per-workspace channel
- [x] Combined compose stack that builds and runs this portal and the [RAG Document API](https://github.com/CamiDev88/rag-document-api) together, with no registry in the way
- [ ] Invitations by email, so a member does not have to register first
- [ ] Ownership transfer, so deleting an account cannot orphan a workspace

## License

[MIT](LICENSE)
