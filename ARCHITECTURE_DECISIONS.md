# Architecture decisions

## D1: Retain the modular monolith

Keep the existing modules, models and working contracts. Do not introduce a
repository layer, a service bus or a new directory tree. Such layers would move
framework calls without reducing the concepts a caller needs to understand.

Use existing model scopes for reusable selection rules. Use an existing action
when it already owns a complete content operation. Add a reader only when it
owns a real query, cache and result contract.

## D2: Parking history has one cache owner

Two controllers currently cache different value shapes under the same key.
Separate keys alone would leave two query implementations. A Parking-owned
reader will cache a bare history list once. Each controller will retain its
existing response envelope. Use a new key so a rolling deployment cannot read
an old envelope as a list. Keep the existing TTL and database-specific SQL.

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

## D3: Search is a model query rule

Move the identical waste search and German spelling variants into one
RubbishStreet scope. Keep year filtering, pagination and response envelopes in
the callers. A general search service would introduce a new interface for one
model and would not hide more complexity.

## D4: Stored event dates do not depend on visibility

The Event saving hook reads accessors which hide dates from unauthenticated
callers before metadata is public. This can erase a valid end date on first save
or on an unrelated update. Normalize the current stored date attributes, then
apply visibility only when presenting them. Keep the existing date/time rules,
including their timezone and next-day interpretation.

## D5: Reuse established owners before adding a layer

Ticket serialization will use the existing translation trait. Location will own
its postal address formatting without adding an automatic API append. Event
controllers will use the existing App base. News content reads and empty values
will join the existing write action. Empty forwarding layers and verified unused
implementations can then be removed with their callers fully migrated.

## D6: Retain differences that express real contracts

Do not merge organisation matchers: their thresholds, normalization, IDs and dry
run behavior differ. Do not replace the legacy admin post endpoint with the full
editor handler: their redirects, JSON, fields and side effects differ. Keep the
festival adapter, legacy content readers and permission aliases.

## Decisions awaiting confirmation

| Decision | Evidence and effect | Work that can proceed independently |
| --- | --- | --- |

| Event/Location/Management relationship ownership | Reverse relationships support deletion guards, imports and navigation. A full separation can change storage or editor workflows. | Local duplicate removal and explicit cycle boundary checks |
| Permission policy | Event writes accept authenticated users; Locations require admin; organisations use a policy; Horizon uses a fixed email. | Preserve rules and add checks without changing access |
| Organisation identity matching | Extraction command and import resolver use different real rules. | Preserve both and describe their separate purposes |
| Unfinished routed scaffold endpoints | Management apiResource exposes methods with missing/empty implementations. Text search does not establish absence of mobile clients. | Remove only code with no routes or other callers |
| Mediathek import behavior | Scheduled command reads and counts a feed but persists nothing. | Keep public command and schedule until intended output is known |

No dependency upgrade, production migration, route retirement or permission
change is implied by this refactor.

## D7: News schedule belongs to the module configuration

The user chose the configurable module schedule. Keep `news.rss_import_cron`
(default minute 15) and remove the central hourly registration. Verify exactly
one schedule entry, the default value and a configured override. This is an
approved cadence change: the extra minute-zero run is removed.

## D8: Enforce established boundaries with existing tools

Use Pest for the seven-module dependency matrix, the installed PHP parser for
direct environment reads, ESLint for shared-type import direction, TypeScript
for consumers, and exact regeneration for generated declarations. No new tool
or production abstraction is required. Mutated violations must fail before a
guard is accepted.

These checks cover static references. PHP dynamic class strings and inline
TypeScript import-type expressions still need review. No current violation was
found in those forms. Existing domain cycles remain documented exceptions; a new
module must receive an explicit dependency policy.
