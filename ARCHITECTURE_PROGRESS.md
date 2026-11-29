# Architecture progress and task pool

## Work boundary

- Source baseline: `307a731` on `master`.
- Work branch: `feature/architecture-entropy`, in the requested isolated worktree.
- Existing main-checkout edits to `PAPERCUTS.md` and deletion of
  `storage/logs/.gitignore` remain untouched.
- The user selected both optional comment and test cleanup. Remove redundant
  comments and tests without useful regression coverage; preserve useful tests.
- No dependency update, push, production operation or destructive migration is
  part of the work.

## Initial inspection

Three independent source audits covered Events/Locations/Management;
News/Parking/Waste/Multimedia and application support; and frontend contracts,
state, imports and tooling. Root inspection covered runtime, manifests, routes,
providers, configuration, test infrastructure, history and deployment.

Baseline counts: 62 application PHP files, 233 module PHP files, 151 frontend
source files and 64 PHP test files. Installed Composer packages match the lockfile.
The PHP container is 8.5.12; Laravel is 12.69.1; the Inertia PHP adapter is
3.0.0-beta2 and its React/Vite packages are 3.7.0; Pest is 3.8.5. The TypeScript baseline passes. Detailed lint evidence is summarized in the
architecture map.

Validation uses a separate OrbStack Compose project with a temporary PostGIS
instance and no published ports. Source and dependency copies belong to the
worktree. Existing containers and databases are not used for the tests. Spin
uses `--skip-pull` and the retry wrapper uses one attempt. The test command bridge
does not accept `--no-interaction`; tests run with `-T` and no prompts. Artisan
generators and other supported commands retain `--no-interaction`.

## Batch method

```mermaid
flowchart LR
    Scan[Scan source and real callers] --> Compare[Compare alternatives and contracts]
    Compare --> Baseline[Add focused behavior baseline]
    Baseline --> Migrate[Migrate all callers]
    Migrate --> Delete[Delete replaced implementation]
    Delete --> Review[Independent review]
    Review --> Check[Focused tests, types and build as needed]
    Check --> Commit[Record evidence and commit one batch]
    Commit --> Scan
```

## Task pool

`Ready` means that the source evidence supports a safe local batch, not that the
implementation or its verification is complete. Tasks can be split into smaller
commits when this makes review easier.

| ID | Task | State | Required evidence |
| --- | --- | --- | --- |
| A01 | Record architecture, ownership, contracts, alternatives and task pool | Complete: c969838 | Check source references and links |
| P01 | One parking history query/cache owner; retain endpoint envelopes | Complete: c8730d9 | Both request orders, hourly aggregation/cutoff, empty history |
| W01 | One waste street search scope across web/V1/V2 | Complete: d9c4161 | German variants, year isolation, all-presence, envelopes and pagination |
| E01 | Separate event stored-date normalization from metadata visibility | Complete: 22ff17c | First save, hidden unrelated save, invalid end, public serialization |
| E02 | Reuse shared controller base and translation serializer | Complete: 88d23d0, 5fc2a67 | Existing event/admin/API and ticket contracts, locale cases |
| L01 | Location owns formatted address | Complete: 2b14a28 | Complete/partial/empty addresses and venue return workflow |
| N01 | Existing post content action owns read/write and empty document | Complete: 43a1c1c | Locale, legacy block names, order and editor body |
| P02 | Remove unused parking CSV path and old request class | Complete: 53a40f9 | Faked active JSON:API import and occupancy timing |
| F01 | One parking display rule; contracts below components | Complete: 446e9bf | Missing readings, zero capacity, full/overfull, all four consumers |
| F02 | One waste street identity/pickup contract | Complete: e527f2d | Typecheck all callers; preserve distinct UI wording |
| F03 | One appearance state owner | Complete: c89b7eb | Multiple subscribers, system updates, persistence, SSR |
| F04 | One Location editor contract | Complete: 85bd3dc | Full TypeScript and caller comparison |
| F05 | Accurate auth props and settings URL ownership | Complete: f6f9220 | Guest/auth typecheck and real SSR navigation/content tests |
| F06 | Remove obsolete festival feed branches and align compatibility fixtures | Complete: cf526d9 | Numeric/identifier routes, both feeds, page fallback, hidden posts and media URLs |
| T01 | Reproducible PHP-to-TS generation with correct Linux path casing | Complete: 6988679 | Parking type has no PHP source; regenerate and typecheck |
| T02 | Architecture guards and CI checks for established boundaries | Complete: 9760143 | Guard failures proved with deliberate mutations; local passing checks |
| T03 | Remove empty tests and repair stale or ineffective fixtures | Complete: 3db85b1, a0baf5d, 6f41ddd, 2208c7d, 57baa7e | No unique contract coverage removed; full-suite comparison |
| T04 | Remove inactive tooling and final-attempt retry delay | Complete: 751a757 | Five wrapper contracts, registered Horizon gate, manifest validation |
| S01 | Remove unused runtime abstractions | Complete: 7218345, 6ba7184 | Full symbol/caller scan, route check, relevant contracts |
| S02 | Remove unused event formatter/track DTOs and shallow auth wrapper | Complete: 6988679, 640e49f | Verify dynamic discovery, regenerate types, build |
| S03 | Simplify generated module scaffold | Complete: 5ad8896 | Baseline providers/routes/commands/config/views and publication paths |
| S04 | Single radio schedule owner | Complete: 4b446c4 | Exact five-minute schedule count; retain execution times |
| D01 | News import cadence | Complete: 023edbd | Retain configurable cron; remove central hourly registration |
| D02 | Domain cycle redesign | Awaiting confirmation | Relationship ownership and stored polymorphic type audit |
| D03 | Permission consistency, API transport and Horizon access | Awaiting confirmation | Explicit product access policy and cookie/token callers |
| D04 | Organisation matching convergence | Awaiting confirmation | Match semantics and migration examples |
| D05 | Routed scaffold endpoint retirement | Awaiting confirmation | External client usage evidence |
| D06 | Mediathek command intended output | Awaiting confirmation | Product/import contract |
| D07 | Remove 44 empty/unused module build files | Awaiting approval | Seven dependency manifests require approval; prepared deletion not applied |
| C01 | Organisation event cache includes page context | Complete: ed9ab05 | Both page orders and cached language switching; existing envelope |
| C02 | Waste pickup projection duplication and cuttings field mismatch | Complete: 80906e3 | All five waste types, sorted output, stored/imported field names |
| C03 | Radio error/input boundary and live test | Complete: 4b446c4 | Injectable input, failure status and retained CLI contract |

## Final validation and stopping point

All approved implementation and test batches are committed. The architecture
map, state owners, dependency graph, compatibility contracts and decision log
reflect the final source. Independent source review found no actionable frontend
or CI regression. Documentation review corrected the Inertia package versions
and the precise location/organisation access rules.

| Check | Final result |
| --- | --- |
| Full PHP suite | 383 tests with deprecation notices; one existing failure; 2,788 assertions; no risky test; 33.40 seconds |
| Remaining failure | Push command rejects its documented `moersfestival:///events/123` URL; retained regression and reproduction in PAPERCUTS.md |
| Baseline comparison | 35 failures reduced to one; repaired fixtures retain or strengthen assertions, and no test is skipped to hide failure |
| Frontend and SSR behavior | 24 tests pass on Node 22 |
| Command-wrapper behavior | Five tests pass on Node 22 and 24 |
| TypeScript and ESLint | Pass with no errors or warnings |
| Client and SSR builds | Pass; existing Inertia source-map warning remains |
| Architecture and generated contracts | Pass, including final full-suite execution; deliberate module/env/type-import/generated-output violations failed during qualification |
| Registration preservation | 187 routes, 283 commands, 10 schedules, 28 event groups and 41 listeners match before/after provider cleanup |
| Formatting and workflow | Pint, relevant Prettier/ESLint checks, actionlint, Bash syntax, Composer validation and final diff checks pass |

The full suite used only the isolated temporary PostgreSQL/PostGIS instance.
The final run was `php artisan test --compact` through Spin with one attempt.
PHP 8.5.12 reports existing deprecations; CI targets PHP 8.4. No browser session,
production traffic/data audit or GitHub CI execution is claimed. PostgreSQL was
executed; the retained MySQL parking-query branch was source-reviewed only.

The remaining architecture tasks D02-D06 need product, access, storage or client
contract decisions. D07 is a prepared 44-file deletion that includes seven
unused module dependency manifests; approval has not arrived, so no part of that
deletion was applied. These pending choices do not block the completed batches.
The broader ideal of removing every domain cycle is not claimed as complete.
Known unrelated bugs and historical data-repair needs remain in PAPERCUTS.md.

The main checkout remains on `307a731` with its original PAPERCUTS edit and
storage/logs/.gitignore deletion. Existing stashes are preserved. No push, merge,
dependency update or production operation was performed. The task worktree and
its commits remain available for review.

## Baseline verification results

- Source audit: complete for the areas listed above; external traffic remains
  unverified.
- TypeScript baseline: passed.
- ESLint baseline: 300 errors and one warning; generated sources account for
  296 errors. The baseline also had four authored errors and one effect warning.
  T02 resolves the lint failures; current lint passes.
- PHP baseline after client/SSR build: 35 failures, 198 tests with deprecation notices, one risky test, 1,464 assertions. No Parking failures. Baseline failures remain separate from refactor regressions.
- Baseline client and SSR builds: passed. SSR emits an existing source-map warning.

## Completed batches

### P01: Canonical parking history

Both controllers use `ParkingOccupancyHistory`. Removed both controller SQL/cache
implementations. The reader owns a bare list and a new cache key; the web and API
envelopes, one-second TTL and 23-hour SQL window are preserved.

New contract tests failed in four request-order cases before the change. All 11
Parking tests then passed with 129 assertions (existing deprecation notices).
Tests cover both request orders, empty data, aggregation, order, cutoff, area
isolation, old cache values and expiry. Root review confirmed the value shape,
query and controller migration. Pint and diff checks passed. PostgreSQL was
executed; the retained MySQL branch was source-reviewed only. Commit title:
`refactor(parking): give occupancy history one cache owner` (`c8730d9`).


### F01: Parking availability and contract ownership

All four consumers use one pure availability calculation. Missing occupancy no
longer becomes an empty parking area. Existing view-specific rounding and warning
thresholds remain. Authored Parking contracts replace the orphan generated type
at its consumers and remove the Home contract's dependency on a UI component.

The old missing-reading rule failed the new regression test. All 13 frontend
behavior tests pass on Node 22 and Node 24. Full TypeScript and focused ESLint
checks pass. Root reviewed all consumer changes and unknown-value output. No
layout/style change was made; browser appearance was not checked in this batch.
Commit title: `refactor(parking): share availability rules and page contracts` (`446e9bf`).


### E01: Event storage is independent of visibility

The saving hook now normalizes current stored attributes through the existing
datetime casts. It no longer reads presentation accessors. Public visibility,
timezones and the 06:00 next-day boundary remain unchanged. No new layer was
added. The 12 new regressions failed in nine cases before the change.

The clean focused set passes 57 tests with 298 assertions. Expanded checks pass
70 tests and retain four known fixture/media/feed failures. The change resolves
ten existing date failures: seven model cases, two festival import cases and the
legacy public end-date case. Root reviewed the current-versus-original attribute
choice and stored/presented separation. Pint and diff checks pass. Existing
production values already erased require a separate data audit; no data recovery
or migration was attempted. Commit title:
`fix(events): normalize stored dates without visibility accessors` (`22ff17c`).


### W01: One waste street search rule

RubbishStreet owns the query scope and spelling variants. The public, V1 and V2
controllers all use it; their three copied variant functions and repeated query
branches are removed. API envelopes, the presence-based all flag, current-year
filter, ordering and public pagination are unchanged. Two existing web test
assertions now address the actual paginator data field.

The 36 focused tests pass before and after the production refactor, with 263
assertions. They cover both German spellings, combined substitutions, case, trim,
year isolation, empty/unmatched results, all=false and pagination. An independent
review found no missed caller or semantic change. Pint and diff checks pass.
Commit title: `refactor(waste): centralize street search rules` (`d9c4161`).


### F02: Waste contracts and display metadata

Street identity and pickup types now have one authored contract. A single
exhaustively typed metadata map supplies summaries and the calendar. All hooks,
search controls, cards and pages migrated. The existing organic labels remain
context-specific (Bioabfall in summaries, Biotonne in the calendar); all colors
and classes are unchanged. Removed duplicate type declarations, maps and unused
icon references from the replaced map. Fetching and storage logic is unchanged.

Full TypeScript and focused ESLint pass. An AST comparison checked all five types'
labels, dot and badge classes against the previous commit. Root reviewed every
caller and the contract layer. Commit title:
`refactor(waste): share frontend contracts and pickup metadata` (`e527f2d`).


### F04: Location form contracts

Create, edit and shared location form now import the same EditableLocation and
ReturnToEvent contracts. Removed exact duplicate declarations; nullable event
context and all form fields are preserved. Full TypeScript and focused ESLint
pass. Root reviewed all three callers. Commit title:
`refactor(locations): share editor form contracts` (`85bd3dc`).


### N01: Post body content has one owner

SyncPostPageContent now owns body reads, inclusive page/block lookup and the empty
document as well as writes. The controller no longer knows legacy block names
or traversal rules. Removed its body reader and empty-document implementation.
The read contract retains stored arrays without applying write normalization,
current-locale lookup without fallback, both block names and null-first order.

Baseline: 24 tests and 226 assertions passed. Final: 28 tests and 266 assertions
passed, including extra null-order cases. These cases detected an initial SQL
ordering difference; retaining collection sorting fixed it. Root reviewed scopes,
relations, locale handling and every caller. Pint and diff checks pass.
Commit title: `refactor(news): make content action own editor documents` (`43a1c1c`).


### E02a: One controller foundation

Four Events controllers now import the existing App controller. Deleted the exact
module duplicate. The plain organisation web controller remains plain because it
does not use this foundation. A Pest architecture rule rejects direct framework
base/utility-trait copies within Events HTTP code; it failed on the old duplicate.
The rule and focused venue/API contracts pass (3 tests, 32 assertions). Root
review found no remaining old base caller. Pint and diff checks pass.
Commit title: `refactor(events): use the shared controller foundation` (`88d23d0`).


### F03: One appearance state owner

A small appearance store owns selection notifications, persistence and the
application-level system-theme listener. The React hook uses useSyncExternalStore
and retains its existing caller API. Unmounting a menu cannot remove the app
listener, and both menus observe the same selection. Storage/cookie keys and the
server snapshot remain unchanged.

All 20 frontend tests pass on Node 22, including seven appearance tests. Targeted
mutations proved that missing notifications and menu-owned system-listener
cleanup fail the tests; both mutations were restored. Full TypeScript and focused
ESLint pass. Root reviewed persistence, SSR and listener lifetime. Browser
interaction has not yet been checked. Commit title:
`fix(ui): give appearance state one owner` (`c89b7eb`).


### P02: One active parking import path

Deleted the unused CSV import methods and old parking request class (92 lines).
Only the existing JSON:API implementation remains. Full caller checks found no
active use of the removed path. No dependency was removed or changed.

An exclusive baseline passed 4 faked import tests with 42 assertions. After
deletion, all 15 Parking tests pass with 171 assertions. Tests preserve update by
name, geographic/field conversion, timestamps, the 299/300-second history boundary
and failure data preservation. Root reviewed the deletion and active path. Pint
and diff checks pass. The existing success exit code on HTTP failure remains and
is recorded in PAPERCUTS. Commit title:
`refactor(parking): remove the unused CSV import path` (`53a40f9`).


### L01: Location owns postal address formatting

All three venue/location projections now call Location::formattedAddress. Removed
the three copied formatters. Model JSON has no new automatic address field.
Complete, street-only, city-only and empty addresses keep their exact output.

The focused set passes 5 tests with 124 assertions. Expanded checks pass 18 cases
and retain one pre-existing locale fixture failure at LocationCrudTest:207. Root
reviewed all projections and the absence of a model append. Pint and diff checks
pass. Commit title: `refactor(locations): centralize postal address formatting` (`2b14a28`).


### E02b: Canonical translation serialization

All translated models use the existing SerializeTranslations implementation.
Ticket and TicketOption migrate to it; duplicate serializers in Ticket,
TicketOption, Feed and the generic App Model are removed. Page and PageBlock
explicitly compose translation serialization before media/child slots, removing
their hidden dependence on the generic model. No new helper or layer was added.

Baseline and final checks both pass 51 tests with 212 assertions. The tests cover
all ten translated models, German/English/fallback, loaded ticket options, page
and block media, and nested slots. Root reviewed every model's owner and the
composition order. Pint and diff checks pass. Commit title:
`refactor(content): use one translation serialization implementation` (`5fc2a67`).


### S01b: Remove dead block media validation

Removed the unused mediaCollectionRules API and its references to the absent
Media Library Pro trait. Caller review found declarations only; active uploads
use their FormRequests and remain unchanged. The three media collection overrides
now declare the array return type required by their base. Block type identifiers,
collection names and slots remain unchanged.

Four new tests failed on the missing trait before removal. The final block/media
set passes 14 tests with 43 assertions, including local JPG/MP3 attachments. Root
reviewed the removed API and its callers. Pint and diff checks pass. No dependency
was added. Commit title: `refactor(content): remove unused block media validation` (`7218345`).


### T01: Reproducible generated frontend contracts

The transformer discovers the actual App/Modules Data and Enum directories with
Linux-correct casing. Dead Track/TrackItem DTOs and the unused event formatter
are removed after caller and discovery review. The generated file now comes
only from PHP; authored Parking contracts already migrated in F01. Prettier
excludes generated output so a general format command cannot introduce drift.

The generator test failed on the old configuration and on a deliberate output
mutation. It now passes with 3 assertions. Full TypeScript passes after Linux
regeneration. Independent review found no remaining caller of the deleted types
or formatter. Existing generator output semantics remain authoritative; no
handwritten declarations remain in the generated file. Commit title:
`refactor(types): generate frontend contracts from canonical PHP sources`.


### C01: Organisation event cache respects pagination

The cache key now includes the resolved page and passes that same page into the
query. The 500-event limit and 120-second TTL remain unchanged. Cached models
already serialize in the current locale; both language orders proved that no
locale key is needed. Replaced the empty EventCollection forwarding class with
the framework ResourceCollection.

Both page-order cases failed before the fix with 501 events. All 5 cases now
pass with 88 assertions, including exact pagination envelopes, language switching
on cached data, visibility scopes and place data. Root reviewed the key/query
agreement and response compatibility. Pint and diff checks pass. Commit title:
`fix(events): isolate organisation event cache by page`.


### S02: Remove unused frontend scaffold and layout forwarding

Removed the unused welcome/sidebar trees, old Echo bootstrap, orphan Ziggy
output, unused time component and alternate auth scaffold. Public and auth
layouts now contain their actual markup; all callers use these canonical layouts.
Removed the unused random quote from shared props and its frontend type.

Exact before/after rendered markup matched for the active layouts. Full
TypeScript, focused lint/format, client and SSR build checks pass. Authentication
checks pass 4 cases with 39 assertions, covering guest and authenticated shared
props. Root checked imports, routes, active Echo setup and the final diff. No
route or dependency changed. Commit title:
`refactor(ui): remove unused scaffold and flatten active layouts`.


### F05: Settings uses Inertia state during server rendering

Shared auth now represents guests as null. The protected Profile page declares
its non-null user requirement explicitly. Settings navigation uses Inertia's URL
instead of global window state; the client-only blank return is removed. The
active link exposes aria-current. A dead commented Input import is removed.

The real Vite/React/Inertia baseline returned no settings content during SSR.
Four new SSR cases pass after the change, covering each settings page and query
and fragment suffixes. Full TypeScript, focused lint/format and client/SSR builds
pass. Root reviewed the authenticated route and current-link behavior. Commit
title: `fix(ui): derive settings navigation from Inertia state`.


### C03 / S04: Explicit radio input and one schedule

Laravel HTTP now owns the radio download; ICal only parses its response body.
The feed URL, UID update rule, fields and Berlin-to-UTC conversions are unchanged.
HTTP, connection and parse failures return a failing command status. HTML is no
longer accepted as an empty calendar. The redundant four-hour module schedule is
removed; the central all-day five-minute schedule retains every execution time.

Replaced the live-network smoke test with faked input and exact persisted-output
checks. Old source failed seven input/error cases and had two schedules. Final
checks pass 9 tests with 64 assertions, including summer/winter conversion, UID
updates, empty feeds, data preservation, errors and API compatibility. Root
reviewed the parser boundary and schedule union. Pint and diff checks pass.
Commit title: `refactor(multimedia): own radio input and scheduling explicitly`.


### C02: One waste pickup projection

RubbishStreet remains the pickup owner. One five-type tour map and matching loop
replace the five copied filter/map blocks. The cuttings type now reads the
actual stored `cuttings_tour` field used by both CSV imports. Date ordering and
the distinct V1, V2 and web response formats remain unchanged.

All four new contracts failed on missing cuttings before the change. Final
focused checks pass 14 tests with 110 assertions, covering all types, same-day
order, comma-separated tours, today/past filtering, unmatched tours and both
imports. Removed the old test that compared the API with the same model method
it called; the new exact response tests replace that coverage. Root reviewed
the mapping and retained ordering. Pint and diff checks pass. Commit title:
`refactor(waste): project pickups from one tour mapping`.


### T03a: Remove test scaffold without regression coverage

Removed the `true is true` example and the duplicate home status-only example.
HomePageTest retains successful rendering plus page data, filtering and SEO
contracts. Removed unused `toBeOne` and `something` scaffold helpers and their
boilerplate comments; Pest binding and database refresh scope are unchanged.

The retained home and architecture set passes 21 tests with 258 assertions. An
independent caller and coverage review found no lost behavior check. Commit
title: `test: remove empty scaffold and duplicate smoke coverage`.


### D01: Keep the configured News schedule

Applied the user's decision: NewsServiceProvider and `news.rss_import_cron` own
the RSS import cadence. Removed the central minute-zero hourly registration.
The module default and configuration override remain unchanged.

The single-schedule assertion failed before removal. Both default and custom
cron contracts now pass (2 tests, 4 assertions). Root reviewed the command match
and boot-time configuration. Expanded import checks retained the pre-existing
default-feed fixture failure, tracked separately in test cleanup. Pint and diff
checks pass. Commit title: `refactor(news): keep the configured import schedule`.


### T02: Enforce current architecture and frontend contracts

Pest checks the documented dependency matrix for all seven modules. An AST check
rejects direct environment reads in runtime PHP; configuration files keep that
responsibility. ESLint prevents authored shared types from importing UI layers.
Generated output is excluded from style lint and covered by regeneration equality
instead. Removed three unused frontend declarations and declared the organisation
slug effect's full dependency list. The installed Inertia setter is stable; the
manual-edit flag only switches from false to true and then skips the update.

CI installs locked Composer and npm packages, runs lint/type/frontend behavior
checks and client/SSR builds, then checks module boundaries and generated types
against PostgreSQL/PostGIS. Existing PHP failures are not silently excluded from
the source suite; this workflow has an explicit architecture scope.

The focused PHP set passes 21 tests with 257 assertions; all 24 frontend tests,
TypeScript and ESLint pass on Node 22. Module and environment mutations both fail;
the source was restored. A forbidden UI type import also fails lint. Independent
review checked current imports, guard limits and CI dependencies; actionlint
passes. Pint and diff checks pass. CI itself has not run on GitHub. Commit title:
`test(architecture): enforce module and frontend contract boundaries`.


### T03b: Repair stale event and location test assumptions

Event administration tests now use the current named routes. Status, JSON and
persisted-state assertions remain unchanged. Location rollback verifies the
complete stored translation map rather than reading an English-only fixture
through the German presentation locale. API response tests use the configured
web guard through real Sanctum middleware, and add a guest-401 check.

The focused batch passes 29 tests with 140 assertions. Root reviewed every
assertion and route. Pint and diff checks pass. These API tests establish the
authenticated response contract; they do not prove browser-cookie or bearer-token
authentication end to end. The current User lacks a token trait and stateful API
middleware is not enabled; that remains part of the pending authentication
decision. Commit title: `test: align event and location fixtures with active contracts`.


### S01c: Delete unreferenced runtime scaffolds

Removed the unused notification-target class hierarchy, old landing controller,
block rendering context and unused translation-trait copy (316 lines). Tracked
caller scans, the explicit block registry, type collectors and runtime routes
showed no consumers. Existing marketing views and live-stream models remain.

All 187 route entries are exactly unchanged, including actions and middleware.
The existing HomePage/PageBlock/PageBlockMedia/MediaUrl/generated-type set passes
25 tests with 234 assertions. Root reviewed the removed source and discovery
boundaries. Pint and diff checks pass. Commit title:
`refactor(core): delete unused runtime scaffolds`.


### T03c: Make feed and public-event fixtures deterministic

Feed tests identify their created record instead of assuming the migration left
an empty table. RSS tests require exactly the three configured/new feeds while
preserving all pre-existing feed IDs. They query the translated external URL
through its explicit German JSON key. Per-URL response sequences now exercise
the second import's changed summary; repeated Http::fake calls had kept serving
the first response. Public-event location fixtures include required coordinates.

Fourteen unique cases are covered by the focused runs. The final RSS-only run
passes 3 tests with 20 assertions; the other 11 cases passed in the preceding
combined run. Root reviewed the unchanged content assertions and the sequence
order. Pint and diff checks pass. Commit title:
`test: isolate feed fixtures and exercise repeated imports`.


### S03: Keep only active module registration

Removed empty command/schedule methods, inherited empty provides methods,
parent-only route boot wrappers and dead config traversal. All seven module
EventServiceProviders were also redundant: the installed Laravel base only
discovers events when instantiated as the framework provider. The subclasses
had empty listener maps and suppressed their only inherited registration. The
application bootstrap already supplies the framework owner, so the seven
registrations and classes are removed without a replacement layer.

Final registration and schedule contracts pass 21 tests with 99 assertions.
Exact before/after inventories match for 187 routes, 283 commands, 10 schedules
(excluding next-run timestamps), 28 event groups and 41 listeners. The single
email-verification listener remains. Config, views, publication paths and
inclusive route binding tests pass. Root reviewed inherited behavior and final
deletion scope. Pint and diff checks pass. Commit title:
`refactor(modules): remove inactive provider scaffolds`.


### T03d: Exercise real import-failure fixtures

The Moers repeated-import test now uses response sequences and proves the venue,
organiser and event-type responses each return 503 on the second import. The
new assertions failed before this fixture fix: repeated Http::fake calls had
kept the first handlers active. All existing stored-data assertions remain.

The complete Moers import file passes 6 tests with 93 assertions. Removed the
old live-URL dispatch-only test, which had no assertion and duplicated the
faked job/dispatch coverage. Removed debug dump output from the organisation API
test without removing assertions. Independent review confirmed no lost unique
coverage; the full suite no longer reports a risky test. Pint and diff checks
pass. Commit title: `test(events): exercise import failures without live requests`.


### T03e: Test console interaction at its public input boundary

Push command tests now use Laravel's named question/confirmation expectations
instead of terminal-key simulation and global Prompt state. The interactive flow
uses a valid HTTPS URL; the independent custom-scheme URL regression remains
unchanged. A real CommandTester test supplies an empty confirmation and proves
that the default cancels without calling either Firebase send method.

The repaired explicit-input and default-cancel cases pass in the full suite.
The console file retains one pre-existing failure: the documented
`moersfestival:///events/123` input is rejected by parse_url. No notification was
sent; Messaging is mocked throughout. Independent review confirmed coverage of
payloads, previews, explicit cancellation and default cancellation. Pint and
diff checks pass. Commit title: `test(console): use explicit prompt contracts`.


### T04: Remove inactive tooling and final-attempt delays

The retry wrapper now sleeps and announces a retry only when another attempt
remains. Attempt limits, output passthrough and success/exhausted/signal exit
codes are preserved. Removed Horizon's parent-only boot override, dead Vite
watcher comments and the broken Composer stan script (PHPStan is not installed).
No dependency changed. The existing Horizon gate body is unchanged.

Five tooling tests pass on Node 22 and 24 using temporary commands and a stub
sleep. Two cases failed on the old final sleep. Tooling tests have their own
`npm run test:tooling` command and CI step. Horizon's actual registered gate
passes 2 cases with 4 assertions. Root reviewed the final diff. Actionlint,
Pint, Prettier, ESLint, Bash syntax, Composer validation and diff checks pass.
Commit title: `refactor(tooling): remove inactive paths and final retry delays`.


### F06: Align festival compatibility with its current feed contract

The fixed nonempty festival feed identifiers now produce an unconditional feed
constraint. Removed the unreachable empty-identifier branch and unused
`feed_aliases` configuration. The page-slug fallback and all visibility scopes
remain. `festival.news.source_feed_id` remains because the News content action
still uses it for page-slug writes.

Fixtures now exercise numeric IDs and identifiers, both festival feed names,
page fallback, pagination, unrelated and hidden-post exclusion, and media URL
shape. The media fake has an explicit disk and URL. The feed assertion uses its
actual posts list; an exclusion assertion checks top-level post results instead
of matching unrelated media IDs. History `6368c3e` confirms the identifier-based
contract predates this cleanup.

The corrected contract file passes against both the original query/config and
the simplified source: 11 tests with 110 assertions, exit 0 with existing
deprecation notices. Root reviewed the complete diff and retained write setting.
Pint and diff checks pass. Commit title:
`refactor(festival): remove obsolete feed selection branches`.
