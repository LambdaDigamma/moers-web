# Architecture map

This map records the source at `307a731` and the changes listed in
[the progress log](ARCHITECTURE_PROGRESS.md). It covers application code, all seven
modules, routes, UI, storage, imports, configuration, tests and delivery. It does
not claim that unused public endpoints have no external clients. Production data
and traffic were not inspected.

## Product and contracts

Mein Moers serves public news, events, parking occupancy and waste collection
information. Editors manage events, locations, organisations, feeds and posts.
Scheduled imports collect municipal, festival, school and radio data. Mobile
clients use versioned APIs. The festival API is an adapter for an older client
contract, not a second event domain.

The application is a modular Laravel monolith. PostgreSQL with PostGIS owns
persistent business state. Eloquent models and scopes own query rules. Inertia
controllers compose page data. React renders the pages. Redis supports production
queues and caches. Horizon runs jobs. Reverb provides broadcasts. A separate Node
process renders the Inertia pages on the server.

```mermaid
flowchart LR
    Public[Public browser] --> Web[Web routes and Inertia controllers]
    Editor[Authenticated editor] --> Auth[Session and access checks]
    Auth --> Web
    Mobile[Mobile clients] --> API[Versioned API and festival adapter]
    Clock[Laravel scheduler] --> Import[Module import commands and jobs]
    External[External feeds and APIs] --> Import
    Web --> Domain[Module models, actions and query rules]
    API --> Domain
    Import --> Domain
    Domain --> DB[(PostgreSQL and PostGIS)]
    Domain --> Media[Shared pages, translations and media]
    Domain --> Cache[(Cache)]
    Import --> Queue[Queue and Horizon]
    Web --> Props[Inertia page contracts]
    Props --> React[React pages and shared UI]
    React --> SSR[Node SSR renderer]
```

## Module and state ownership

| Owner | Authoritative state and responsibility | Public interface | Dependencies |
| --- | --- | --- | --- |
| Events | Event hierarchy, stored dates, visible schedules, publication/archive state, tickets, event imports | Models/scopes, event Data object, web/API routes, import commands | Locations, Management, shared pages/media; News for Instagram import |
| Locations | Coordinates, postal address, translated names/tags, media, curated import protection | Location model, CRUD, authenticated API | Events for reverse relation, deletion guard and return navigation; shared pages/media |
| Management | Organisations, groups, membership, imported organisation identity | Organisation model/policy, routes, import resolver | Locations; Events route and organiser extraction |
| News | Feeds, posts, publications, translated body content, RSS identity, feed order | Models/scopes, content action, public/admin routes, V1 API, import commands | Shared pages/blocks/media and translations |
| Parking | Current capacity/opening state, imported occupancy, hourly history | Parking models, web routes, V1 API, update command, snapshot job | Municipal JSON:API, PostGIS, Apple Maps, media |
| Waste | Yearly street/tour assignments and collection dates | Street query rules, pickup projection, CSV imports, web and V1/V2 APIs | Excel/CSV import, in-memory pickup model |
| Multimedia | Radio ICS identity, translated programme text, broadcast dates | Radio model, import command, V1 API | ICS parser and shared translations |
| App identity | Users, sessions, API tokens and admin aliases | Authentication routes, middleware, User predicates, policies | Laravel sessions, Passport, Bouncer |
| App content | Pages, ordered blocks, translated block content, media metadata | Page/Block models, block registry, MediaData | Spatie Media Library, translatable, filesystem |
| App composition | Home statistics, sitemap, festival compatibility serialization | Home controller, sitemap command, compatibility controller/serializer | Public module interfaces |
| UI state | Search input, forms, selected appearance, browser-only display state | Hooks, page props and UI components | Inertia server props; persisted appearance preference |

Server data remains authoritative for publication, permissions, dates and stored
occupancy. UI state must not define these rules again. Cached values are derived
state. Each cache key must have one owner and one value shape. The serializer for
a web page or API applies its envelope after reading the cached value.

## Dependency graph and boundaries

The following graph records real domain relationships. It does not treat the
`App` composition root as a reusable domain dependency.

```mermaid
flowchart TD
    Composition[App home, sitemap and festival composition] --> Events
    Composition --> News
    Composition --> Parking
    Composition --> Waste
    Composition --> Management
    Composition --> Locations
    Events -->|place and venue import| Locations
    Locations -->|event relation, deletion guard, return navigation| Events
    Events -->|organisation and import identity| Management
    Management -->|organisation event route and extraction| Events
    Management -->|postal location| Locations
    Events -->|Instagram post import| News
    Events --> Shared[App shared identity, pages, media and translations]
    Locations --> Shared
    Management --> Shared
    News --> Shared
    Parking --> Shared
    Waste --> Shared
    Multimedia --> Shared
```

The Events/Locations and Events/Management cycles predate this work. They are
explicit retained exceptions while their storage and workflow contracts remain.
They are not permission to add further cycles. Removing them needs a separate
choice about relationship ownership. Moving Eloquent models can also affect
stored polymorphic media type names.

The frontend scan found no static local import cycle in 151 JS/TS source files
(446 local import edges at the baseline). One reversed dependency is
`types/home.ts` importing its parking contract from a UI component. Contracts
belong below components in the dependency graph.

```mermaid
flowchart TD
    Pages[Pages] --> Layouts[Layouts]
    Pages --> Components[Shared and feature components]
    Pages --> Hooks[Hooks]
    Components --> Hooks
    Pages --> Contracts[Page contracts and generated DTO types]
    Components --> Contracts
    Hooks --> Contracts
    Pages --> Rules[Pure display rules]
    Components --> Rules
    Rules --> Contracts
```

## Interfaces that must stay compatible

- Waste V1 returns an object with `data`; V2 returns a bare array. Presence of
  `all`, including `all=false`, removes the API current-year restriction. The
  public web page always uses the current year and pagination.
- The cold-cache parking API has a nested history envelope at
  `data.past_occupancy.data.data`. The web page uses a bare history list. Keep
  these contracts until a client migration is agreed.
- The festival adapter retains collection aliases, stringified location extras
  and tags, media placeholders and its pagination shapes.
- Legacy event title keys and old imported description cleanup protect stored
  records. Keep their read fallbacks without a data migration.
- Post bodies accept both `tiptap-text` and `tip-tap-text` block types. Locale
  fallback and block order are part of the read contract.
- Admin aliases in User include permission and role names used by seeders and
  factories. They are compatibility rules with real callers.
- Event writes, location writes, organisation writes and Horizon use different
  authorization rules. A refactor must not silently broaden or narrow access.

## Technical solutions and operational limits

| Area | Current implementation | Constraint |
| --- | --- | --- |
| Runtime | PHP 8.5.12 container; Laravel 12.69.1 in lockfile | Do not change runtime or dependencies in this refactor |
| Frontend | React 19, Inertia 3.0.0-beta2, Tailwind 4, Vite 7, TypeScript 5 | Existing generated guidance still says Inertia 2; inspect lockfiles and installed APIs |
| Modules | nwidart modules 12; manifests, providers and PSR-4 maps | Dynamic module discovery exists; do not delete providers on text search alone |
| Storage | PostgreSQL/PostGIS; spatial columns; migrations in modules | Test real PostgreSQL queries; no destructive production migrations |
| Content | Eloquent, Spatie translatable/Data/Media Library, Tiptap and pages/blocks | Keep locale and legacy block semantics |
| HTTP imports | Laravel HTTP, Saloon JSON:API, ICal, XML parser and SimpleXML | Different input formats justify separate adapters |
| Authentication | Web sessions, Passport API guard, Bouncer permissions; Sanctum installed | Installed packages alone do not establish active caller use |
| Cache | Laravel cache facade, short-lived API/query entries | Cache shape and request context must be explicit |
| Background work | Laravel scheduler, queue, Horizon, Reverb | Never run import schedules against production as a verification step |
| Logs/errors | Laravel reporting, CLI output, importer-specific media fallback | Keep intentional missing-media fallback; investigate swallowed import failures separately |
| Environment | Values read through config files | No `env()` calls found in scanned application/module runtime PHP |
| Build | Root Vite client and SSR build; per-module generated Vite scaffolds also present | Verify dynamic/public use before removing scaffolds |
| Delivery | Spin/OrbStack locally; Docker build/publish and production deployment workflows | No push, deploy or credential changes in this task |

## Duplicate implementation inventory

Each row has a complete migration task in the progress log. Differences that are
actual contracts are recorded separately in the decision log.

| Concept | Baseline owners | Planned authoritative owner |
| --- | --- | --- |
| Hourly parking history and cache | Parking web and API controllers | Parking-owned history reader; endpoint envelopes stay local |
| Waste street search/transliteration | Public, V1 and V2 controllers | RubbishStreet query scope |
| Parking availability display | Card, index, detail and home hero | Pure parking display rule and shared contract |
| Event stored date normalization | Saving hook coupled to visibility accessors | Event storage normalization independent of presentation |
| Ticket translation serialization | Ticket, TicketOption and shared trait | Existing SerializeTranslations trait |
| Location postal address | Two venue editor projections and location controller | Location formatted address method |
| Controller foundation | App base and Events base | Existing App controller |
| News document read/write and empty body | Controller and SyncPostPageContent | Existing content action |
| Imported parking persistence | Active JSON:API and unused CSV path | Existing JSON:API path |
| Radio schedule | Module provider and central scheduler | One central schedule after exact schedule verification |
| News schedule | Configurable module schedule and central hourly schedule | Pending cadence decision |
| Frontend DTO declarations | PHP generation plus manually maintained generated parking type | Explicit authored page contract or a real PHP DTO, then reproducible generation |

## Convention and verification gaps

- PHP tests are colocated in `app`, module trees and `tests`; Pest binds the app
  TestCase and RefreshDatabase to the entire tree. Preserve test discovery.
- Existing tests include weak status-only API checks, a live radio download and
  stale public waste pagination assertions. Add behavior checks with each batch.
- TypeScript compilation passes at baseline. ESLint reports 300 errors and one
  warning: 290 errors in generated Ziggy, six in generated DTO declarations,
  four in authored source, plus one hook dependency warning.
- The TypeScript generator scans lowercase `modules` instead of `Modules`.
  Linux path casing must be tested. Generated parking types have no PHP source.
- Current CI formats code and commits it; it does not enforce the full set of
  architecture, type and focused contract checks.
- Module providers contain copied generated view/config/translation traversal.
  Remove only capabilities with verified absence of callers; do not add a base
  provider just to retain unused features.
- A retry wrapper repeats any failed command, including tests. Use one attempt
  for validation so failures are not repeated or hidden.

For change decisions, alternatives and the deletion test, see
[ARCHITECTURE_DECISIONS.md](ARCHITECTURE_DECISIONS.md). For evidence and remaining
work, see [ARCHITECTURE_PROGRESS.md](ARCHITECTURE_PROGRESS.md).

## Enforced checks

The architecture workflow installs dependencies from both lockfiles before
checking the frontend; Ziggy's frontend package comes from Composer. It uses
Node 22 and PHP 8.4 with PostgreSQL/PostGIS. The local qualification runtime uses
PHP 8.5.12, which reports existing dependency/config deprecations.

```mermaid
flowchart LR
    Source[Authored PHP and TypeScript] --> PHP[Pest module matrix and environment AST check]
    Source --> TS[TypeScript and ESLint import direction]
    PHPTypes[PHP Data and Enum classes] --> Generate[Generate temporary TypeScript]
    Generate --> Equal[Compare committed declarations]
    TS --> Behavior[Frontend behavior and SSR tests]
    Behavior --> Build[Client and SSR build]
```

Local commands (inside the configured Spin runtime):

- `npm run lint:check`, `npm run types`, `npm run test:frontend`, `npm run test:tooling`, `npm run build:ssr`.
- `php artisan test --compact tests/Unit/ArchitectureTest.php tests/Feature/GeneratedTypeScriptTest.php Modules/Events/tests/Unit/EventControllerArchitectureTest.php`.

Run the affected domain contracts for behavior changes. The architecture workflow
does not stand in for the full PHP suite. Static guards do not resolve runtime
class strings or inline TypeScript import types; review these explicitly.
