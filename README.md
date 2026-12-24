# Laravel Shortcuts for Software Agencies

[![Latest Version on Packagist](https://img.shields.io/packagist/v/bisual/laravel-shortcuts.svg?style=flat-square)](https://packagist.org/packages/bisual/laravel-shortcuts)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/bisual/laravel-shortcuts/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/bisual/laravel-shortcuts/actions?query=workflow%3ATests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/bisual/laravel-shortcuts/pint.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/bisual/laravel-shortcuts/actions?query=workflow%3APint+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/bisual/laravel-shortcuts.svg?style=flat-square)](https://packagist.org/packages/bisual/laravel-shortcuts)

This is where your description should go. Limit it to a paragraph or two. Consider adding a small example.

## Installation

You can install the package via composer:

```bash
composer require bisual/laravel-shortcuts
```

You can publish and run the migrations with:

```bash
php artisan vendor:publish --tag="shortcuts-migrations"
php artisan migrate
```

You can publish the config file with:

```bash
php artisan vendor:publish --tag="shortcuts-config"
```

This is the contents of the published config file:

```php
return [
];
```

Optionally, you can publish the views using

```bash
php artisan vendor:publish --tag="laravel-shortcuts-views"
```

## Artisan generators

The package registers generators for repositories, DTOs, form requests, MCP tools, and a resource bundle. Generated PHP lives under the usual Laravel `App\` namespaces. Controllers go to `App\Http\Controllers\API`.

### `make:repository`

Creates a class in `app/Repositories`. The `Repository` suffix is added if you omit it.

```bash
php artisan make:repository Post
php artisan make:repository Post --model=Post
```

Without `--model`, you get an empty `final` class. With `--model=Post` (or `App\Models\Post`), the class extends `CrudRepository`, sets `$model`, and includes `@extends CrudRepository<Post>`.

### `make:dto`

Creates a `final readonly` class in `app/DTOs`. The name is normalized to a `DTO` suffix (`RegisterUser` and `RegisterUserDTO` both become `RegisterUserDTO`).

```bash
php artisan make:dto RegisterUser
```

### `make:request-dto`

Creates a matching DTO and a form request in `app/Http/Requests`. `RegisterUser` yields `RegisterUserDTO` plus `RegisterUserRequest` with empty `rules()`, `authorize(): true`, and a `dto()` method.

```bash
php artisan make:request-dto RegisterUser
```

### `make:mcp-crud-resource`

Requires [`laravel/mcp`](https://github.com/laravel/mcp). Creates `app/Mcp/Cruds/{Name}CrudMcp.php` extending `CrudMcpResource`.

```bash
php artisan make:mcp-crud-resource Post
php artisan make:mcp-crud-resource Post --model=Post --repository=PostRepository
```

### `make:mcp-tool`

Requires `laravel/mcp`. Creates a standalone custom tool in `app/Mcp/Tools`.

```bash
php artisan make:mcp-tool ResolveTaskByCode --description="Resolve a product task by code or git branch"
```

### `make:bisual-resource`

Scaffolds an Eloquent model and optional companions. The name is the model (`Post`). If the model already exists, the command fails.

```bash
php artisan make:bisual-resource Post -crfspd
php artisan make:bisual-resource Post -cr --mcp
```

If you omit the name or flags, Laravel Prompts asks for the model name and which components to generate.

| Flag | Long name | Generates |
| --- | --- | --- |
| `-c` | `--controller` | `App\Http\Controllers\API\PostController` extending `CrudController` |
| `-r` | `--repository` | `PostRepository` bound to `Post` |
| `-f` | `--factory` | Laravel factory |
| `-s` | `--seeder` | Laravel seeder |
| `-p` | `--policy` | Laravel policy for the model |
| `-d` | `--dto` | `StorePostDTO` and `UpdatePostDTO` |
| `-m` | `--migration` | Laravel migration |
| | `--mcp` | `App\Mcp\Cruds\PostCrudMcp` |
| `-a` | `--all` | All of the above (including `--mcp`) |

Factory, seeder, policy, migration, and the model itself are delegated to Laravel's `make:*` commands.

When `-c` and `-d` are used together, the command also runs `make:request-dto` for `StorePost` and `UpdatePost`, and the controller wires:

```php
public static $storeRequestClass = StorePostRequest::class;
public static $updateRequestClass = UpdatePostRequest::class;
```

With `-c` and no `-d`, those properties are empty arrays (a minimal CRUD controller). Routes are not registered automatically.

## MCP CRUD (`CrudMcpResource`)

Optional integration with [Laravel MCP](https://github.com/laravel/mcp). Install it in the app:

```bash
composer require laravel/mcp
```

Declare a resource the same way you declare a `CrudController`, then spread `::tools()` into your MCP server:

```php
namespace App\Mcp\Cruds;

use App\Models\CompanyProduct;
use App\Repositories\CompanyProductRepository;
use Bisual\LaravelShortcuts\Mcp\CrudMcpResource;
use Illuminate\Contracts\Auth\Authenticatable;

final class CompanyProductCrudMcp extends CrudMcpResource
{
    public static string $model = CompanyProduct::class;
    public static string $repository = CompanyProductRepository::class;

    public static ?array $only = ['index', 'show']; // which tools to register

    public static array $abilities = [
        'index' => 'index', // Policy uses index instead of viewAny
    ];

    public static function prepareIndexParams(array &$params, Authenticatable $user): void
    {
        // e.g. force a scope
    }
}
```

```php
use App\Mcp\Cruds\CompanyProductCrudMcp;
use App\Mcp\Cruds\ProductTaskCrudMcp;
use Bisual\LaravelShortcuts\Mcp\CrudMcpResource;
use Laravel\Mcp\Server;

final class BisualServer extends Server
{
    protected function boot(): void
    {
        $this->tools = [
            ...CrudMcpResource::toolsFrom([
                CompanyProductCrudMcp::class,
                ProductTaskCrudMcp::class,
            ]),
        ];
    }
}
```

`toolsFrom()` (and `::tools()` for a single resource) **auto-registers** `crud-query-guide` once: the shared CrudRepository dialect (`with` / WHERE / scopes / append). Each `*-index` / `*-show` tool only lists the model catalog (allowed relations, scopes, filters) and points to that guide.

| Property | Role |
| --- | --- |
| `$model` / `$repository` | Same as `CrudController` |
| `$only` / `$except` | Which actions become MCP tools (`index`, `show`, `store`, `update`, `destroy`) |
| `$authorize` | Whether each action calls the model Policy |
| `$abilities` | Map action → Gate ability (defaults: `viewAny`, `view`, `create`, `update`, `delete`) |
| `$indexQueryValidations` | Extra index rules (merged with the CrudRepository catalog) |
| `$storeRequestClass` / `$updateRequestClass` | Array rules or FormRequest class |
| `$descriptions` | Optional tool description overrides per action |
| `$mcp_relation_depth` | Depth of relation tree documented for LLMs on index/show (default `2`). Nesting is limited to roots in `$mcp_with` when set |
| `$mcp_with` | Allowlist of eager-load relation roots **or nested paths** with `..` for MCP (`null` = auto-discover, `[]` = none). Nested entries are documented as-is; enforcement allows any nesting under an allowed root. |
| `$mcp_scopes` | Allowlist of local scopes the client may pass (`null` = auto, `[]` = none; hooks may still inject after enforcement) |
| `$mcp_filterable` | Allowlist of column filters on index (`null` = fillable/casts/key, `[]` = none) |
| `$rateLimitMaxAttempts` / `$rateLimitDecaySeconds` | Optional rate limit for CRUD MCP tools (`null` = off) |
| `$extraTools` | Extra standalone tool classes mixed into `::tools()` |
| `prepareIndexParams` / `prepareStoreData` / `prepareUpdateData` | Hooks before the repository call |
| `enforceMcpQueryAllowlists` | Rejects `with` / `scopes` / filters outside the allowlists (runs before `prepareIndexParams`) |

Tool input schemas are built from `CrudRepository::parameterDefinitions()` (the reserved params `index` / `show` already understand), so LLMs see the same dialect as the HTTP API: `with`, `order_by`, `page`, `per_page`, `limit`, `scopes`, `search`, `append`, `without`, `select`, plus `id` for show/update/destroy. Additional column filters can still be passed through on index (same as the repository), constrained by `$mcp_filterable` when set.

Index/show tool **descriptions** list only the model catalog (relations / scopes / filters / searchable) and point to `crud-query-guide` for syntax. Prefer `CrudMcpResource::toolsFrom([...])` so the guide is registered once when exposing several resources.

Example allowlists:

```php
final class CompanyProductCrudMcp extends CrudMcpResource
{
    public static ?array $mcp_with = [
        'company',
        'company_product_phases',
        'company_product_phases..company_product_phase_boards',
        'company_product_phases..company_product_phase_boards..company_product_phase_board_cols',
    ];
    public static ?array $mcp_scopes = ['isActive'];
    public static ?array $mcp_filterable = ['id', 'title', 'code', 'company_id'];
    public static int $mcp_relation_depth = 1;
}
```

### Custom authenticated tools

For non-CRUD tools, extend `Bisual\LaravelShortcuts\Mcp\AuthenticatedMcpTool`:

```php
use Bisual\LaravelShortcuts\Mcp\AuthenticatedMcpTool;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

final class CompanyChatSearchTool extends AuthenticatedMcpTool
{
    protected ?int $rateLimitMaxAttempts = 30;

    protected function rules(): array
    {
        return ['company_product_id' => 'required|integer|exists:company_products,id'];
    }

    protected function authorize(Request $request, Authenticatable $user, array $validated): void
    {
        // Gate::authorize(...) or throw AuthorizationException
    }

    protected function run(Request $request, Authenticatable $user, array $validated): Response
    {
        return Response::json([/* ... */]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'company_product_id' => $schema->integer()->required(),
        ];
    }
}
```

The pipeline is: authenticate → rate limit → validate `rules()` → `authorize()` → `run()`, with shared mapping of `AuthorizationException` / `ValidationException` / `Throwable` to `Response::error`. CRUD tools use the same pipeline under the hood.

## Custom query params usage

You can build different formats of query params to handle sort, select and with in different depths of your query.

#### -- WITH --

To indicate depth within your query param 'with' you should use this format.

```bash
?with=relation..relation2..relation3
```
The '..' character indicates one level deeper. Hidden relation checks apply to single-dot paths in `with` exactly as to `..` paths.

`scopes` only accepts local Eloquent scopes (`?scopes=active,forUser:12`); builder methods and macros such as `withTrashed` answer 422.

#### -- ORDER BY --

You can simply indicate the field to order by entering it in your query as you have done all your life.

```bash
?order_by=created_at
```

But you can also choose which fields of your relations to order and in which depth to do it, as well as indicate 'order_by_direction' in the same string.

```bash
?order_by=relation..relation2..relation3.created_at:desc
```

_If you do not indicate your 'order_by_direction' with ':' next to the field to sort by, it will sort in 'asc' direction by default_.

#### -- SELECT --

You can indicate a single field of your main table to get only that information (you don't need to add the id).

```bash
?select=name
```

And once again, you can choose what information about your relationship you receive at the same time. Different fields of the same relationship level will be separated by '|'.

```bash
?select=relation..relation2..relation3.name|description
```

#### -- FILTER BY RELATION ATTRIBUTE --

You can filter parent rows by an attribute of a related model. The same value rules as for normal attribute filters apply (`null`, `notnull`, enums, comma-separated lists, booleans, numeric equality, or `LIKE` for strings).

```bash
# HTTP query string — use "-" (PHP turns "." into "_" in query keys)
?records-is_archived=false

# PHP / tinker / arrays — use "."
YourRepository::index(params: [
    'author.company_id' => 1,
]);
```

- `.` — programmatic params (`author.name`, `records.is_archived`)
- `-` — HTTP query keys (`author-name`, `records-is_archived`)

BelongsTo / HasMany / similar relations use `whereHas`. MorphTo relations use `whereHasMorph` and only query morph types that actually have that column.

When you also pass `with=relation` and use the `.` form (`relation.attribute=value`), the constraint is applied both to parent existence and to the eager-loaded relation. The `-` form still filters parents, but does not constrain the eager load.

```bash
?with=author&author.company_id=1
```

#### ⚙️ Generalities

In all cases, to separate different relationships, regardless of the depth level, they must be separated by a ','.

```bash
?with=users,relation..relation2
?order_by=users.name,relation..relation2.created_at:desc
?select=users.name,relation..relation2.title|description|created_at
```

**NOTE**: The query param 'order_by_direction' is not necessary when using laravel-shortcuts since it is applied directly in 'order_by', using it could cause errors.

#### 🔒 Hidden fields are not queryable

Attributes and relations hidden from serialization (`$hidden`, or not listed in `$visible`) cannot be referenced by query params. `index` / `show` (HTTP and MCP) answer **422** `Field \`x\` is not queryable.` for:

- `select`, `order_by`, column filters (`?password=…`, `?table.password=…`, `?secret->path=…`),
- relation filters and `with` constraints (`relation-attribute`, `relation.attribute`, at any depth),
- `with` of a hidden relation at any depth (MorphTo is checked against every type it can point to),
- `append` of a hidden attribute, or of anything that is not a real accessor.

Names are compared ignoring letter case, and in `append` also the naming style (`secretPreview`, `secret_preview`). Unknown or non-relation names in `with` are rejected with a validation error (422 over HTTP). Declaring the return type of relation methods is recommended (`public function author(): BelongsTo`); untyped ones are recognised in the usual shapes (a direct relation chain, a variable holding one, or delegation to another relation). Other shapes need the return type.

Otherwise a hidden value could be used as an oracle (filter or order by it) even if it never appears in the JSON. Hidden fields in `$searchable`, `$mcp_filterable` or `$mcp_with` throw a `LogicException`. Code that loads data on purpose (`->with()` inside a repository, `makeVisible()`) is not affected; a trusted internal call that must filter by a hidden column can use `HiddenAttributeGuard::bypass(fn () => Repository::index([...]))`.

## Protected endpoints and challenges

A sensitive endpoint (reveal a password, download a VPN profile, power off a server…) follows five steps:

1. **Authenticate** — `auth:api` (or your guard) middleware.
2. **Validate** — FormRequest / `$request->validate()`.
3. **Authorize** — Policy (`$this->authorize(...)` or `can:` middleware).
4. **Challenge** — the user proves again who they are (password or e-mail code). Optional per endpoint.
5. **Process** — do the work.

Step 4 is provided by the challenge module (`Bisual\LaravelShortcuts\Challenge`).

### Setup

```bash
php artisan vendor:publish --tag=shortcuts-migrations   # create_user_challenges_table
php artisan vendor:publish --tag=shortcuts-config        # optional: shortcuts.challenge.*
php artisan migrate
```

Register the routes inside your authenticated API group (they inherit its prefix and middleware):

```php
use Bisual\LaravelShortcuts\Challenge\Challenge;

Route::middleware('auth:api')->group(function () {
    Challenge::routes(); // POST user-challenges, POST user-challenges/{user_challenge}/verify
});
```

Schedule the cleanup: `Schedule::command('shortcuts:prune-user-challenges')->daily();` (deletes challenges older than `shortcuts.challenge.prune_after_days`, 30 by default).

### Protecting an endpoint

```php
// In any controller using the RequiresChallenge trait, after authorizing:
public function secrets(Request $request, int $id): JsonResponse
{
    $credential = CredentialRepository::show($id);
    $this->authorize('reveal', $credential);
    $this->challenge($request);          // consumes one use of the token or throws a 428

    return response()->json(/* ... */);
}

// Or as route middleware, after auth (and after `can:` if you authorize there):
Route::get('me/vpn-config', VpnConfigController::class)->middleware('challenge');
```

Without a valid token the endpoint answers **428 Precondition Required**:

```json
{
  "error_code": "challenge_required | challenge_invalid | challenge_expired",
  "message": "This action needs an extra verification.",
  "available_types": ["password", "email"],
  "duration_options": [
    { "value": "once_2m", "ttl_minutes": 2, "max_uses": 1 },
    { "value": "5m", "ttl_minutes": 5, "max_uses": null },
    { "value": "10m", "ttl_minutes": 10, "max_uses": null }
  ]
}
```

`available_types` only contains `email` when the account has no password.

### Client flow

1. `POST user-challenges` `{ type: password|email, duration_option, captcha_token? }` → `201 { id, type, duration_option, otp_expires_at }`. E-mail challenges send a 6-digit code (mail only, never stored in clear). Throttled to 1 per minute per user (**429**). **409** when the app guard denies it (e.g. impersonation).
2. `POST user-challenges/{id}/verify` `{ password }` or `{ code }` → `200 { token, token_expires_at, uses_left }`. The token is returned only here and stored hashed (sha256).
   - **422** wrong answer with `attempts_left` (and `errors.password|code`); **422** with `status: "failed"` after 5 wrong answers;
   - **409** challenge no longer pending, **410** pending challenge expired (10 min), **404** not found or not yours. In all these cases start a new challenge.
3. Retry the protected request with the header `X-Challenge-Token: <token>`. `once_2m` allows one use; `5m` / `10m` any number of uses until expiry. Uses are consumed atomically.

### App-specific pieces (contracts)

| Contract | Default | Purpose |
|---|---|---|
| `Challenge\Contracts\ChallengeCaptchaVerifier` | `NullChallengeCaptchaVerifier` (no captcha) | `verify(Authenticatable $user, ?string $captcha_token, Request $request): bool` — e.g. Cloudflare Turnstile; return `true` to skip (local, desktop app header…). |
| `Challenge\Contracts\ChallengeOtpNotifier` | `MailChallengeOtpNotifier` (mail-only notification) | `send(Authenticatable $user, string $code, UserChallenge $challenge): void` — never persist the code. |
| `Challenge\Contracts\ChallengeGuard` | `AllowAllChallengeGuard` | `denyReason(Authenticatable $user, Request $request): ?string` — return a message to refuse (409), e.g. impersonation tokens. |

Set them in `config/shortcuts.php` (`challenge.captcha_verifier`, `challenge.otp_notifier`, `challenge.guard`) or bind them in a service provider:

```php
$this->app->bind(ChallengeCaptchaVerifier::class, TurnstileChallengeCaptchaVerifier::class);
```

Other `shortcuts.challenge.*` keys: `user_model`, `table`, `header`, `captcha_field` (`captcha_token`), `route_prefix`, `otp_length`, `pending_ttl_minutes`, `max_attempts`, `throttle.store_per_minute`, `throttle.verify_per_minute`, `prune_after_days`. `ChallengeManager::forgetUser($user)` deletes a user's challenges (e.g. when revoking access).

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
