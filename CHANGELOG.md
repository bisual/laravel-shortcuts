# Changelog

All notable changes to `laravel-shortcuts` will be documented in this file.

## v1.6.2 - Unreleased

### What's Changed

* **Behaviour change — `scopes` only accepts local Eloquent scopes** (`scopeX` methods or `#[Scope]`), including scopes injected through params. Any other name, builder methods and macros such as `withTrashed` included, answers **422**.
* Hidden relation checks now apply to single-dot paths in `with` exactly as to `..` paths.
* **Behaviour change — unknown or non-relation names in `with` are rejected** with a validation error (422 over HTTP), as are relation filters that go through one after a relation. Declaring the return type of relation methods is recommended; untyped ones are recognised in the usual shapes (a direct relation chain, a variable holding one, or delegation to another relation). Other shapes need the return type.
* `$hidden` / `$visible` checks on query params ignore letter case, and `append` also ignores the naming style (`secretPreview`, `secret_preview`).
* The MCP catalog discovers relations with the same rules as `with`, without running other model methods.
* **Behaviour change — nested relation filters** (`relation.relation2.column`) apply the column to the last relation of the path instead of the first one, and through a MorphTo only the types that have the next relation can match. Filters on a self-referencing relation compare the related row instead of the parent.

## v1.6.1 - 2026-12-14

### What's Changed

* **Challenge: captcha removed.** `ChallengeCaptchaVerifier`, its `NullChallengeCaptchaVerifier` default, the `captcha_field` config key and the `captcha_token` parameter of `ChallengeManager::create()` are gone: the challenge is verified only by password or e-mail code (rate limited). Apps that need a captcha can add it in their own layer.
* Challenge: the e-mail verification code is also included in the subject of the message.

## v1.6.0 - 2026-12-12

### What's Changed

* New challenge module (`Bisual\LaravelShortcuts\Challenge`): step-up verification by password or e-mail code for sensitive endpoints. `UserChallenge` model and publishable migration (`--tag=shortcuts-migrations`), `Challenge::routes()` (`POST user-challenges`, `POST user-challenges/{id}/verify`, throttled), `challenge` route middleware and an opt-in `RequiresChallenge` trait that answer **428** with `error_code`, `available_types` and `duration_options`, token in the `X-Challenge-Token` header (stored hashed, consumed atomically), contracts `ChallengeCaptchaVerifier`, `ChallengeOtpNotifier` and `ChallengeGuard`, `shortcuts:prune-user-challenges` command and `shortcuts.challenge.*` config.
* **Behaviour change — hidden fields are not queryable** (`Bisual\LaravelShortcuts\Security\HiddenAttributeGuard`). `CrudRepository::index()` / `show()` (and therefore `CrudController` and the MCP CRUD tools) now answer **422** “Field `x` is not queryable.” when a parameter references a hidden attribute or relation (in `$hidden`, or outside `$visible`): `select`, `order_by`, column filters (also table-qualified `table.column` and JSON `column->path`), `relation.attribute` / `relation-attribute` filters and `with` constraints, `with` of a hidden relation at any depth (MorphTo checked against every possible type) and `append`. `append` must also name a real accessor: appending a plain column or an unknown name is now rejected. Before, hidden fields could be used as an oracle (filter/order by them) or loaded even if they were not serialized.
* `$searchable` with a hidden field, or `$mcp_filterable` / `$mcp_with` exposing hidden fields, throw a `LogicException` (programming error). MCP relation discovery, filterable attributes and appends no longer advertise hidden ones.
* Trusted internal code that really needs to filter by a hidden column can wrap the call in `HiddenAttributeGuard::bypass(fn () => …)`.
* Fix: `CrudMcpActionTool` rate limiting used the non-existent `JSON_SORT_KEYS` constant.

## v1.5.10 - 2026-10-27

### What's Changed

* Fix `select` on nested BelongsTo / MorphTo eager loads: do not project the parent FK onto the related table (e.g. `origin_product_task_id` on `product_tasks`). Also keep BelongsTo / MorphTo FKs on a parent when that parent itself uses a limited `select`.

## v1.5.9 - 2026-10-23

### What's Changed

* `CrudController::index`: run the optional `$callback` before `authorize('viewAny')`, and authorize with the final `$params` (so injected scopes like `forUser` are visible to the policy).

## v1.5.8 - 2026-10-23

### What's Changed

* MCP: abstract `shouldRegister` on `CrudMcpResource` and `AuthenticatedMcpTool`; `CrudMcpActionTool` / `CrudQueryGuideTool` wire it for Laravel MCP eligibility.
* MCP: read model `$relation_definitions` in `ModelMcpQueryGuide` so relation catalogs include LLM-facing descriptions.

## v1.5.7 - 2026-10-19

### What's Changed

* BP2310 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/32

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.5.6...v1.5.7

## v1.5.6 - 2026-10-13

### What's Changed

* BP2271 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/31

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.5.5...v1.5.6

## v1.5.5 - 2026-10-13

### What's Changed

* Use Laravel `whereLike` / `orWhereLike` for `$searchable` and string filters so searches stay case-insensitive on PostgreSQL.

## v1.5.4 - 2026-10-06

### What's Changed

* BP2199 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/30

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.5.3...v1.5.4

## v1.5.3 - 2026-09-22

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.5.2...v1.5.3

## v1.5.2 - 2026-09-22

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.5.1...v1.5.2

## v1.5.1 - 2026-09-22

### What's Changed

* BP2205 into main by @polribas14 in https://github.com/bisual/laravel-shortcuts/pull/29

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.5.0...v1.5.1

## v1.5.0 - 2026-09-21

### What's Changed

* chore(deps): bump aglipanci/laravel-pint-action from 2.3.1 to 2.6 by @dependabot[bot] in https://github.com/bisual/laravel-shortcuts/pull/27
* feat: add MCP CRUD support and validation enhancements by @polribas14 in https://github.com/bisual/laravel-shortcuts/pull/28

### New Contributors

* @polribas14 made their first contribution in https://github.com/bisual/laravel-shortcuts/pull/28

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.4.0...v1.5.0

## Unreleased

### Added

- `AuthenticatedMcpTool` + `HandlesMcpToolRequest` for shared MCP auth / rate-limit / validation / authorize / error mapping. Custom tools extend `AuthenticatedMcpTool`; `CrudMcpActionTool` uses the same pipeline.
- `ModelMcpQueryGuide` introspects Eloquent models (relations with depth, appends, filterable attributes, scopes, searchable) and documents the CrudRepository WHERE/`with`/`append`/`scopes` dialect for LLMs. CRUD index/show tool descriptions and schema fields are enriched automatically (`$mcp_relation_depth`, optional `$rateLimitMaxAttempts` on `CrudMcpResource`).
- `CrudQueryGuideTool` (`crud-query-guide`) auto-registered once via `CrudMcpResource::tools()` / `toolsFrom()` with the shared WHERE/`with`/`scopes`/`append` dialect. Index/show descriptions keep only the model catalog and link to that tool.
- `CrudMcpResource` MCP allowlists: `$mcp_with`, `$mcp_scopes`, `$mcp_filterable` (`null` = auto-discover, array = document + enforce via `enforceMcpQueryAllowlists()` before `prepareIndexParams`). `$mcp_with` accepts nested paths with `..` for documentation (e.g. `phases..boards`); enforcement allows nesting under any allowed root.- `CrudRepository::parameterDefinitions()` / `indexValidationRules()` / `showValidationRules()` documenting reserved index/show params (shared with HTTP validation and MCP schemas). Removed `ControllerValidationHelper` in favor of calling `CrudRepository::indexValidationRules()` directly.
- `CrudMcpResource` + `CrudMcpActionTool` to expose CRUD over Laravel MCP with Policy authorization. Supports `$extraTools` and `$parameterDefinitionOverrides`.
- Artisan commands `make:mcp-crud-resource`, `make:mcp-tool`, and `make:bisual-resource --mcp`.

## v1.4.0 - 2026-09-16

### What's Changed

* Bump aglipanci/laravel-pint-action from 2.2.0 to 2.3.1 by @dependabot[bot] in https://github.com/bisual/laravel-shortcuts/pull/26
* BP1699 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/20
* BP1314 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.3.2...v1.4.0

## v1.3.1 - 2026-06-10

### What's Changed

* BP1682 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/16

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.3.0...v1.3.1

## v1.3.0 - 2026-05-17

### Added

- Support for Laravel 13.

### Changed

- Updated CI matrix to test Laravel 10–13.
- Migrated dev tooling to Larastan 3, Pest 4, and PHPUnit 12 for Laravel 13 compatibility.

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.2.0...v1.3.0

## v1.2.0 - 2026-05-13

### What's Changed

* BP1418 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/15

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.1.5...v1.2.0

## v1.1.5 - 2026-03-02

### What's Changed

* BP1392 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.1.4...v1.1.5

## v1.1.4 - 2026-02-23

### What's Changed

* BP1342 into main by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/13

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.1.3...v1.1.4

## v1.1.3 - 2025-06-09

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.1.2...v1.1.3

## v1.1.2 - 2025-06-07

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.1.1...v1.1.2

## v1.1.1 - 2025-06-06

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.1.0...v1.1.1

## v1.1.0 - 2025-06-02

### What's Changed

* fix: properly handle FormRequest lifecycle in CRUD controller by @ericmp33 in https://github.com/bisual/laravel-shortcuts/pull/10

### New Contributors

* @ericmp33 made their first contribution in https://github.com/bisual/laravel-shortcuts/pull/10

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.0.3...v1.1.0

## v1.0.3 - 2025-04-10

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.0.2...v1.0.3

## v1.0.2 - 2025-03-25

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.0.0...v1.0.2

## v1.0.1 - 2025-03-25

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v1.0.0...v1.0.1

## v1.0.0 - 2025-03-25

### What's Changed

* FEAT-querParserRefactor into main by @franaral27 in https://github.com/bisual/laravel-shortcuts/pull/9

### New Contributors

* @franaral27 made their first contribution in https://github.com/bisual/laravel-shortcuts/pull/9

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.4.0...v1.0.0

## v0.4.0 - 2025-03-13

Support for laravel 12.

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.3.1...v0.4.0

## v0.3.1 - 2025-03-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.3.0...v0.3.1

## v0.3.0 - 2024-12-04

- New **scopes** in query parameters. Use it such as: `?name=Pol&scopes=scopeName1:param1:param2,scopeName2,scopeName3:param1` .

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.13...v0.3.0

## v0.2.13 - 2024-12-04

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.12...v0.2.13

## v0.2.12 - 2024-12-03

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.11...v0.2.12

## v0.2.11 - 2024-11-11

### What's Changed

* FEAT-storeRequestClass into main by @emondelodev in https://github.com/bisual/laravel-shortcuts/pull/8

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.10...v0.2.11

## v0.2.10 - 2024-11-07

### What's Changed

* FEAT-attrs into main by @emondelodev in https://github.com/bisual/laravel-shortcuts/pull/7

### New Contributors

* @emondelodev made their first contribution in https://github.com/bisual/laravel-shortcuts/pull/7

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.9...v0.2.10

## v0.2.9 - 2024-11-05

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.8...v0.2.9

## v0.2.8 - 2024-11-04

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.7...v0.2.8

## v0.2.7 - 2024-11-04

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.6...v0.2.7

## v0.2.6 - 2024-10-17

- Breaking feature: CrudController: $authorize to array

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.5...v0.2.6

## v0.2.5 - 2024-10-17

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.4...v0.2.5

## v0.2.4 - 2024-08-29

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.3...v0.2.4

## v0.2.3 - 2024-08-29

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.2...v0.2.3

## v0.2.2 - 2024-08-19

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.1...v0.2.2

## v0.2.1 - 2024-07-02

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.2.0...v0.2.1

## v0.2.0 - 2024-07-02

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.1.1...v0.2.0

## v0.1.1 - 2024-07-02

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.1.0...v0.1.1

## v0.1.0 - 2024-04-15

- Support for Laravel 11
  **Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.30...v0.1.0

## v0.0.30 - 2024-03-27

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.29...v0.0.30

## v0.0.29 - 2024-02-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.28...v0.0.29

## v0.0.28 - 2024-01-26

- Index() method from CrudRepository will now automatically handle date-casted attributes and filter them using Eloquent's whereDate() method.

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.27...v0.0.28

## v0.0.27 - 2024-01-09

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.26...v0.0.27

## v0.0.26 - 2023-12-14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.24...v0.0.26

## v0.0.25 - 2023-12-14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.24...v0.0.25

- index() working with "IN" and querying through relationships

## v0.0.24 - 2023-12-13

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.23...v0.0.24

## v0.0.23 - 2023-11-14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.22...v0.0.23

## v0.0.22 - 2023-11-14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.21...v0.0.22

## v0.0.21 - 2023-08-29

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.20...v0.0.21

## v0.0.20 - 2023-08-23

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.19...v0.0.20

## v0.0.19 - 2023-08-14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.18...v0.0.19

## v0.0.18 - 2023-08-10

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.17...v0.0.18

## v0.0.17 - 2023-08-04

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.16...v0.0.17

## v0.0.16 - 2023-07-06

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.15...v0.0.16

## v0.0.15 - 2023-07-03

### What's Changed

- Bump dependabot/fetch-metadata from 1.5.1 to 1.6.0 by @dependabot in https://github.com/bisual/laravel-shortcuts/pull/4

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.14...v0.0.15

## v0.0.14 - 2023-06-29

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.13...v0.0.14

## v0.0.13 - 2023-06-27

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.12...v0.0.13

## v0.0.12 - 2023-06-14

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.11...v0.0.12

## v0.0.11 - 2023-06-08

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.10...v0.0.11

## v0.0.10 - 2023-05-30

### What's Changed

- Bump dependabot/fetch-metadata from 1.4.0 to 1.5.1 by @dependabot in https://github.com/bisual/laravel-shortcuts/pull/3

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.9...v0.0.10

## v0.0.9 - 2023-04-25

### What's Changed

- Bump dependabot/fetch-metadata from 1.3.6 to 1.4.0 by @dependabot in https://github.com/bisual/laravel-shortcuts/pull/1

### New Contributors

- @dependabot made their first contribution in https://github.com/bisual/laravel-shortcuts/pull/1

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.8...v0.0.9

## v0.0.8 - 2023-04-20

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.7...v0.0.8

## v0.0.7 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.6...v0.0.7

## v0.0.6 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.5...v0.0.6

## v0.0.5 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.4...v0.0.5

## v0.0.4 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.3...v0.0.4

## v0.0.3 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.2...v0.0.3

## v0.0.2 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/compare/v0.0.1...v0.0.2

## v0.0.1 - 2023-04-12

**Full Changelog**: https://github.com/bisual/laravel-shortcuts/commits/v0.0.1
