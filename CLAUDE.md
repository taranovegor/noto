# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Commands

All commands are run inside Docker containers via the Makefile. The app uses RoadRunner (not PHP-FPM).

```bash
make start            # Start containers (Docker Compose)
make stop             # Stop containers
make build            # Build Docker images

make test             # Run all tests
make test-unit        # Run unit tests only
make test-integration # Run integration tests only
make test-coverage    # Generate HTML coverage report in ./coverage/

make cs               # Dry-run PHP CS Fixer (check only)
make cs-fix           # Auto-fix code style
make phpstan          # Static analysis (level 6)
```

To run a single test file or method, exec into the app container and run:
```bash
php bin/phpunit tests/Unit/Entity/TaskTest.php
php bin/phpunit --filter testMethodName
```

## Architecture

**Noto** is a Symfony 8 microservice for structured task/project management, exposed as a JSON REST API.

### Architectural Style

Layered architecture with domain grouping inside service layer:

- **Controller** — thin, handles HTTP only. No business logic.
- **Service** — business logic, grouped by domain (`Service/Task/`, `Service/Relation/`, etc.)
- **Repository** — persistence, one per entity. Flat, no nesting.
- **Entity** — Doctrine ORM entities. Flat, no inheritance hierarchy.
- **Dto** — request/response data transfer objects, grouped by domain.
- **Enum** — PHP backed enums for finite value sets.

### Directory Structure

```
src/
├── Component/          # Reusable, self-contained components (Searcher, etc.)
│   └── Searcher/       # Generic search/filter/sort component
├── Controller/Api/     # One controller per domain (TaskController, ProjectController)
├── Dto/
│   ├── Task/           # CreateTaskDto, UpdateTaskDto, TaskResponseDto
│   └── Project/        # CreateProjectDto, ProjectResponseDto
├── Entity/             # Ref, Link, Task, Project, Note, Notebook, Memo, Stash,
│                       #   Attachment, Extraction, Flashcard, ... (flat)
├── Enum/               # TaskStatus, TaskPriority, RefType, LinkKind, ...
├── EventListener/      # Doctrine lifecycle hooks (timestamps, etc.)
├── Repository/         # One repository per entity (flat)
└── Service/
    ├── Task/           # TaskManager, TaskCodeGenerator
    ├── Project/        # ProjectManager
    ├── Ref/            # RefDereferencer (Ref → concrete entity)
    └── Link/           # Linker, LinkResolver
```

**Component/** — Directory for self-contained, reusable components that serve multiple domains. Each component is domain-agnostic and can be used across services. Example: `Searcher` handles filtering, sorting, and pagination for any entity.

### Naming Conventions

- Entities: singular nouns (`Task`, `Project`, `Ref`)
- Enums: `{Entity}{Field}` pattern (`TaskStatus`, `TaskPriority`, `RefType`)
- Services: `{Entity}Manager` for CRUD logic, specific names for specific jobs (`TaskCodeGenerator`)
- DTOs: `{Action}{Entity}Dto` for input (`CreateTaskDto`), `{Entity}ResponseDto` for output
- Controllers: `{Entity}Controller`
- Repositories: `{Entity}Repository`

### Request Flow

`HTTP → RoadRunner → Symfony Kernel → Controller → Service → Repository → Doctrine → PostgreSQL`

- Controllers use PHP attributes for routing and OpenAPI docs (NelmioApiDoc)
- All routes are prefixed with `/api` (configured in `config/routes.yaml`)
- Services handle business logic; repositories handle persistence
- Flusher (src/Service/Flusher.php) is injected wherever a Doctrine flush is needed, keeping EntityManager out of controllers

### Key Entities

- **`Task`** — work item with `status` (`TaskStatus`), `priority` (`TaskPriority`), deadline, note. Belongs to `Project`. Has human-readable code like `PRJ-42`.
- **`Project`** — container for tasks. Has unique 3-char `prefix` and `taskCounter` for code generation.
- **`Ref`** — registry entry for polymorphic relationships. Stores `id` + `RefType`;
  shares its UUID with the owning entity (`Ref.id === Entity.id`).
- **`Link`** — directed edge between two `Ref` entries (source → target) with `kind`
  (`LinkKind`: Ownership / Derivation / Reference); unique on (source, target, kind).

All entities use UUID v7 as primary keys.

### Polymorphic Relations (Ref + Link)

Every entity that participates in cross-entity linking implements
`ReferenceableInterface` (via `ReferenceableTrait`) and shares its PK with a `Ref`
row. Links reference `Ref` entries with real foreign keys, ensuring referential
integrity. `Service/Ref/RefDereferencer` resolves a `Ref` back to the concrete
entity by type; `Service/Link/LinkResolver` resolves linked entities.

### Enums

- `TaskStatus`: backlog, in_progress, done
- `TaskPriority`: low, medium, high
- `RefType`: attachment, extraction, flashcard, memo, note, notebook, project,
  stash, task, user
- `LinkKind`: ownership, derivation, reference

### Testing

- **Unit tests**: `tests/Unit/` — services, DTOs, entities in isolation
- **Integration tests**: `tests/Integration/` — full HTTP stack with Alice fixtures (`fixtures/`)
- Test environment uses `.env.test` with separate database
- PHPUnit fails on any deprecation, notice, or warning (`phpunit.dist.xml`)

---

## Search & Filtering

List endpoints support **filtering**, **sorting**, and **pagination** via query parameters. The search system is implemented in `src/Component/Searcher/` and powered by a DTO-based resolver (`SearchDtoValueResolver`).

### Quick Example

```
GET /api/tasks?filter[status]=in:backlog,in_progress&sort=-id&limit=20&offset=0
```

### Parameters

| Parameter      | Syntax                        | Default              | Example                                                             |
|----------------|-------------------------------|----------------------|---------------------------------------------------------------------|
| **Pagination** | `limit=N&offset=N`            | `limit=20, offset=0` | `limit=10&offset=5`                                                 |
| **Sorting**    | `sort=field` or `sort=-field` | (none)               | `sort=-priority;deadline` (DESC by priority, then ASC by deadline)  |
| **Filtering**  | `filter[field]=op:value`      | (none)               | `filter[status]=in:todo,done&filter[deadline]=gte:2025-01-01`       |

### Operators & Syntax

- `eq:` or omit operator — equality
- `in:value1,value2` — matches one of values (comma-separated)
- `not_in:value1,value2` — excludes values (comma-separated)
- `gte:`, `lte:`, `gt:`, `lt:`, `neq:` — comparisons
- Multiple conditions for same field: `filter[status]=in:todo,backlog;neq:done` (semicolon-separated)
- Multiple sort fields: `sort=-priority;deadline` (semicolon-separated)

See `src/Component/Searcher/Enum/FilterOperator.php` for all supported operators.

### Response

```json
{
  "data": [ { "id": "...", "name": "..." } ],
  "pagination": { "total": 73, "limit": 20, "offset": 0 }
}
```

To add a new filterable/sortable field to an endpoint, update the corresponding `SearchDefinition` (e.g., `TaskSearchDefinition`) and add the field to the DTO's `Searchable` attribute.

---

## MCP Server

The project includes an MCP server exposing task and project management capabilities. The server provides:

- **Resources** — read-only access to projects and tasks (e.g., `project://`, `task://{id}`)
- **Tools** — create, update, and search tasks/projects with filtering and pagination
- **Text edits** — update tools take `edits`: fragment replacements in long text fields, marked with `#[EditableText]` on the update DTO. A full replacement of such a field requires the `version` the agent read; a stale version is refused with the current record.

All resources and tools are fully documented with examples and parameter details. Configuration is in `config/packages/mcp.yaml`.

The server sends clients the instructions from the file at `MCP_INSTRUCTIONS_FILE`. By default it is `config/mcp/instructions.md`, which holds only neutral rules. To use private instructions on a deployment, point `MCP_INSTRUCTIONS_FILE` to a file outside the repository and restart the workers.

Each project has an optional `instructions` field: Markdown rules for writing its tasks. Agents read it through the `get_project` tool.

---

## Architectural Rules

Established design decisions. Full rationale lives in `docs/` (see `docs/README.md`
for the index; `docs/entity-model-guide.md` is the canonical guide for extending
the data model) — **consult the relevant design doc before designing or implementing
a feature**. These rules override default instincts:

### Data modeling

- **Ref/Link graph holds knowledge only** (content and its relations: Note,
  Flashcard, Clip, wiki-link). Operational data (logs, schedules, reminders, suggestions, jobs,
  revisions) lives in plain tables with an FK to `refs`, never as graph nodes.
  Membership test — all three must hold: (1) content references it, (2) it should be
  embedded, (3) the AI pipeline produces it as content.
- **Structural parenthood = real FK** (`Task.project`, `Note.notebook`).
  `Link(Ownership)` only where an FK is impossible due to polymorphism (Attachment).
  Never duplicate an FK with an Ownership link. `RefType::getParentType()` is derived
  metadata, never a basis for creating data.
- **JSONB is for immutable snapshots/logs** (review sections, suggestion payload,
  extraction request snapshot). Mutable state gets real columns or a child table —
  never a JSON blob (lost updates, no FKs, no cheap queries).
- **Statuses are homonyms, not one concept.** Classify before coding:
  machine work phase → `JobLifecycleTrait` (pending/processing/done/failed + timestamps
  + error, guards in methods); user-facing label (TaskStatus) → plain enum, zero
  transition logic; algorithm-owned state (FSRS) → lives inside its service;
  milestone progress (opened/completed/read) → nullable timestamps, not an enum.
  No universal state machine; no symfony/workflow.

### AI layer

- **Own AI component, no symfony/ai** (unstable; abstractions oversized for one
  embedder/one store). Typed DTOs over metadata string-bags. `Component/Ai` stays
  domain-agnostic: needing `RefDereferencer` or app entities means the code belongs
  in `Service/` (e.g. `Service/Assistant`).
- **Embedding asymmetry is a contract**: `embedDocuments()` vs `embedQuery()`
  (Voyage `input_type`) — two methods, not a parameter.
- **AI may CREATE new content only in a quarantined state** (extraction results,
  pending flashcards awaiting approval, clip summaries — decoration on AI-owned
  fields). **AI never MUTATES or LINKS existing content directly** — such changes
  go through Suggestion staging (confirm/reject); enforcement by construction
  (scoped tokens/tools), not by prompt. No `delete` operation is ever exposed
  to agents — archive at most.
- **AI enrichment is decoration, not a load-bearing wall**: an AI step failing must
  not fail the parent job (summary/suggestions are skipped, job still completes).
- **Postgres is the source of truth; Meilisearch is a rebuildable projection**
  (rebuilt from the `embeddings` table without re-calling the embedding API).
- Any retriever/chunker change must be validated with the eval harness
  (see `docs/rag-design.md`), not by feel.

### Product filters

- **Zero-input rule**: features requiring manual upkeep or regular filling-in are
  rejected (see `docs/ideas-parked.md`). Design automation + rare confirm/reject.
- **Capture never fails and never asks questions**: persist immediately, enrich
  asynchronously, surface parse errors as warnings — never block or lose input.

---

## Working with Claude Code

### Diagnosing vs. Fixing

When you encounter a problem (test failures, unexpected behavior, unclear architecture), **stop and ask for clarification instead of attempting multiple fixes**:

- **Diagnose briefly** — understand what's wrong
- **Ask or suggest** — propose a hypothesis or ask what you should do next
- **Wait for answer** — let the user confirm the approach
- **Fix once** — implement the solution with confidence, not trial-and-error

This applies to:
- Test failures with unclear root causes
- Architectural decisions with multiple valid solutions
- Unexpected behavior in external systems (Serializer, Validator, etc.)
- Ambiguous requirements

Reason: Saves tokens and ensures the fix matches your intent, not my guess.
