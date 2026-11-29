# Architecture decisions

## ADR-01: Retain the modular monolith

Keep the existing modules, models and working contracts. Do not introduce a
repository layer, a service bus or a new directory tree. Such layers would move
framework calls without reducing the concepts a caller needs to understand.

Use existing model scopes for reusable selection rules. Use an existing action
when it already owns a complete content operation. Add a reader only when it
owns a real query, cache and result contract.

## ADR-02: Parking history has one cache owner

The baseline controllers cached different value shapes under the same key.
Separate keys alone would leave two query implementations. A Parking-owned
reader now caches a bare history list once. Each controller retains its existing
response envelope. A new key prevents reading an old envelope as a list during
deployment. The existing TTL and database-specific SQL remain.

Deletion test: removing the reader would copy query, cache and cutoff logic back
into both controllers. The reader therefore contains real complexity.

```mermaid
sequenceDiagram
    participant Web as Parking web controller
    participant API as Parking API controller
    participant Reader as Parking history reader
    participant Cache as History cache
    participant DB as Occupancy table
    Web->>Reader: Read history for area
    Reader->>Cache: Get canonical list
    alt Cache miss
        Reader->>DB: Aggregate last 23 hours by hour
        DB-->>Reader: Ordered list
        Reader->>Cache: Store list
    end
    Reader-->>Web: List
    API->>Reader: Read same area
    Reader->>Cache: Get canonical list
    Reader-->>API: List
    Note over Web,API: Each endpoint applies its own existing envelope
```

## ADR-03: Search is a model query rule

The identical waste search and German spelling variants now use one
RubbishStreet scope. Keep year filtering, pagination and response envelopes in
the callers. A general search service would introduce a new interface for one
model and would not hide more complexity.

## ADR-04: Stored event dates do not depend on visibility

The baseline Event saving hook read accessors which hide dates from
unauthenticated callers before metadata is public. This erased valid end dates
on first save or on unrelated updates. The hook now normalizes current stored
date attributes and applies visibility only when presenting them. The existing
date/time rules, timezone and next-day interpretation remain.

## ADR-05: Reuse established owners before adding a layer

Ticket serialization uses the existing translation trait. Location owns postal
address formatting without an automatic API append. Event controllers use the
existing App base. News content reads and empty values use the existing write
action. Replaced forwarding layers and verified unused implementations are
removed, and all their active callers are migrated.

## ADR-06: Retain differences that express real contracts

Do not merge organisation matchers: their thresholds, normalization, IDs and dry
run behavior differ. Do not replace the legacy admin post endpoint with the full
editor handler: their redirects, JSON, fields and side effects differ. Keep the
festival adapter, legacy content readers and permission aliases.

## Decisions awaiting confirmation

| Task | Decision | Evidence and effect | Work that can proceed independently |
| --- | --- | --- | --- |
| D02 | Event/Location/Management relationship ownership | Reverse relationships support deletion guards, imports and navigation. A full separation can change storage or editor workflows. | Local duplicate removal and explicit cycle boundary checks |
| D03 | Permission and API transport policy | Event writes accept authenticated users. Location web writes require admin access; API reads require auth:sanctum. Organisation creation requires authentication; editing checks the update policy. Horizon uses a fixed email. Confirm cookie/bearer transport for location APIs before changing guards or token traits. | Preserve rules and add checks without changing access |
| D04 | Organisation identity matching | Extraction command and import resolver use different real rules. | Preserve both and describe their separate purposes |
| D05 | Unfinished routed scaffold endpoints | Management apiResource exposes methods with missing/empty implementations. Text search does not establish absence of mobile clients. | Remove only code with no routes or other callers |
| D06 | Mediathek import behavior | Scheduled command reads and counts a feed but persists nothing. | Keep public command and schedule until intended output is known |
| D07 | Empty module build scaffold | 44 unused files include seven package manifests with development dependencies. Source and output assets are empty; root workspaces/builds do not use them and module Vite view calls are commented. Dependency-manifest removal requires approval under AGENTS.md. | Keep the prepared deletion separate; root builds and active module registration already checked |

No dependency upgrade, production migration, route retirement or permission
change is implied by this refactor.

## ADR-07: News schedule belongs to the module configuration

The user chose the configurable module schedule. Keep `news.rss_import_cron`
(default minute 15) and remove the central hourly registration. Verify exactly
one schedule entry, the default value and a configured override. This is an
approved cadence change: the extra minute-zero run is removed.

## ADR-08: Enforce established boundaries with existing tools

Use Pest for the seven-module dependency matrix, the installed PHP parser for
direct environment reads, ESLint for shared-type import direction, TypeScript
for consumers, and exact regeneration for generated declarations. No new tool
or production abstraction is required. Mutated violations must fail before a
guard is accepted.

These checks cover static references. PHP dynamic class strings and inline
TypeScript import-type expressions still need review. No current violation was
found in those forms. Existing domain cycles remain documented exceptions; a new
module must receive an explicit dependency policy.


## ADR-09: Keep festival feed and page-writing contracts distinct

The public festival feed routes accept an ID or identifier. Festival news uses
`moers-festival-news` and `moers-festival-instagram`, plus the optional configured
page-slug fallback. History commit `6368c3e` established that read contract.
Obsolete feed-alias configuration and branches that assumed an empty identifier
list are removed; neither changes the current query result.

Keep `festival.news.source_feed_id` and `FESTIVAL_NEWS_FEED_ID`: the News content
action still uses this configuration when writing festival page slugs. Sharing
this write setting with the read query would restore a retired behavior.
Tests must exercise the current contract, including media disk configuration,
without changing the external media URL shape.

## ADR-10: Keep framework registration with its active owner

Laravel's application bootstrap owns event discovery. The seven module event
providers had no listeners and did not add discovery under the installed Laravel
version. Their registrations and classes are removed. Route, command, schedule
and listener inventories remain equal. Config, view and publish capabilities
with active runtime use remain in their module providers.

Deletion test: removing those subclasses removes code without copying behavior
to callers. A new provider base class would preserve unnecessary indirection.
