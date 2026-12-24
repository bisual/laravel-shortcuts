<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\Mcp\CrudMcpActionTool;
use Bisual\LaravelShortcuts\Mcp\CrudMcpResource;
use Bisual\LaravelShortcuts\Mcp\ModelMcpQueryGuide;
use Bisual\LaravelShortcuts\Security\HiddenAttributeGuard;
use Bisual\LaravelShortcuts\Tests\Fixtures\ChallengeUser;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardBadSearchableRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardCompany;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardCompanyMcpResource;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardCompanyRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardProject;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardSecretMcpResource;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardSecretRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardServer;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardWhitelistedRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\HiddenGuardEnvironment;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

// Fixture classes share one file; load it before the datasets reference them.
require_once __DIR__.'/../Fixtures/HiddenGuardEnvironment.php';

beforeEach(function (): void {
    HiddenGuardEnvironment::setUp();
});

/**
 * Root GuardCompany (→ projects → servers → secrets morph) — every one must be rejected.
 */
dataset('company leaks', [
    'select hidden column' => [['select' => 'api_token']],
    'case variant: hidden relation' => [['with' => 'Secrets']],
    'case variant: nested hidden relation, double dot' => [['with' => 'PROJECTS..SERVERS..SECRETS']],
    'case variant: nested hidden relation, single dot' => [['with' => 'projects.servers.Secrets']],
    'case variant: select column' => [['select' => 'API_TOKEN']],
    'case variant: select qualified column' => [['select' => 'guard_companies.Api_Token']],
    'case variant: select nested column' => [['with' => 'projects', 'select' => 'projects.INTERNAL_NOTES']],
    'case variant: order by column' => [['order_by' => 'Api_Token:desc']],
    'case variant: filter column' => [['API_TOKEN' => HiddenGuardEnvironment::LEAK]],
    'case variant: filter json path' => [['Api_Token->value' => 'x']],
    'case variant: relation filter' => [['projects-Internal_Notes' => 'LEAK']],
    'case variant: hidden accessor' => [['append' => 'SECRET_PREVIEW']],
    'case variant: appended column' => [['append' => 'Api_Token']],
    'select hidden column among others' => [['select' => 'name|api_token']],
    'select qualified hidden column' => [['select' => 'id|guard_companies.api_token as t']],
    'order by hidden column' => [['order_by' => 'api_token:desc']],
    'order by hidden column, second order' => [['order_by' => 'name:asc,api_token:desc']],
    'filter hidden column' => [['api_token' => HiddenGuardEnvironment::LEAK]],
    'filter json path of hidden column' => [['api_token->value' => 'x']],
    'with hidden relation' => [['with' => 'secrets']],
    'with hidden relation at level 3' => [['with' => 'projects..servers..secrets']],
    'with hidden relation behind a visible one' => [['with' => 'projects,projects..servers..secrets']],
    'with hidden relation, single dots' => [['with' => 'projects.servers.secrets']],
    'with hidden relation, dot then double dot' => [['with' => 'projects.servers..secrets']],
    'with hidden relation, double dot then dot' => [['with' => 'projects..servers.secrets']],
    'select hidden column of nested relation' => [['with' => 'projects..servers', 'select' => 'projects..servers.root_password']],
    'select hidden column of relation' => [['with' => 'projects', 'select' => 'projects.title|internal_notes']],
    'order by hidden column of relation' => [['with' => 'projects', 'order_by' => 'projects.internal_notes:asc']],
    'relation filter on hidden column (dash)' => [['projects-internal_notes' => 'LEAK']],
    'append hidden accessor' => [['append' => 'secret_preview']],
    'append hidden accessor, camel case' => [['append' => 'secretPreview']],
    'append hidden accessor, studly case' => [['append' => 'SecretPreview']],
    'append hidden accessor, kebab case' => [['append' => 'secret-preview']],
    'append hidden accessor, without separator' => [['append' => 'secretpreview']],
    'append hidden accessor among others' => [['append' => 'display_name,secretPreview']],
    'append hidden accessor of relation, camel case' => [['with' => 'projects..company', 'append' => 'projects.company.secretPreview']],
    'append hidden column' => [['append' => 'api_token']],
    'append column that is not an accessor' => [['append' => 'name']],
    'append hidden column of relation' => [['with' => 'projects', 'append' => 'projects.internal_notes']],
    'append hidden column of nested relation' => [['with' => 'projects..servers', 'append' => 'projects.servers.root_password']],
    'append through hidden relation' => [['with' => 'secrets', 'append' => 'secrets.masked_name']],
]);

/**
 * Root GuardSecret (MorphTo secretable → GuardServer | GuardCompany).
 */
dataset('secret leaks', [
    'select hidden root column' => [['select' => 'name|password']],
    'case variant: hidden root column' => [['PASSWORD' => HiddenGuardEnvironment::LEAK.'-ssh']],
    'case variant: hidden relation behind morphTo, double dot' => [['with' => 'secretable..Secrets']],
    'case variant: hidden relation behind morphTo, single dot' => [['with' => 'Secretable.SECRETS']],
    'filter hidden root column' => [['password' => HiddenGuardEnvironment::LEAK.'-ssh']],
    'with hidden relation behind morphTo' => [['with' => 'secretable..secrets']],
    'with hidden relation behind morphTo, single dot' => [['with' => 'secretable.secrets']],
    'with hidden relation behind morphTo, mixed' => [['with' => 'secretable..project.servers..secrets']],
    'select hidden column behind morphTo' => [['with' => 'secretable', 'select' => 'secretable.api_token']],
    'append hidden column behind morphTo' => [['with' => 'secretable', 'append' => 'secretable.api_token']],
    'root → morphTo → relation → relation hidden column' => [['with' => 'secretable..project..servers', 'select' => 'secretable..project..servers.root_password']],
]);

/**
 * Keys with dots never reach Laravel over HTTP (PHP turns `.` into `_` in query keys), but they do
 * through MCP and internal repository calls: checked against the repository directly.
 */
dataset('dotted filter leaks', [
    'table-qualified hidden column' => [GuardCompanyRepository::class, ['guard_companies.api_token' => 'LEAK%']],
    'with constraint on hidden column' => [GuardCompanyRepository::class, ['with' => 'projects', 'projects.internal_notes' => 'LEAK']],
    'relation filter on hidden column' => [GuardCompanyRepository::class, ['projects.internal_notes' => 'LEAK']],
    'nested relation filter on hidden column' => [GuardCompanyRepository::class, ['projects.servers.root_password' => 'LEAK']],
    'nested relation filter through hidden relation' => [GuardCompanyRepository::class, ['projects.servers.secrets.name' => 'ssh']],
    'constraint on hidden column behind morphTo' => [GuardSecretRepository::class, ['with' => 'secretable', 'secretable.root_password' => 'LEAK']],
    'filter on hidden column behind morphTo' => [GuardSecretRepository::class, ['secretable.api_token' => 'LEAK']],
    'root → morphTo → relation hidden column filter' => [GuardSecretRepository::class, ['secretable.project.internal_notes' => 'LEAK']],
]);

dataset('company allowed', [
    'nested with' => [['with' => 'projects..servers']],
    'select visible' => [['select' => 'name']],
    'order by visible' => [['order_by' => 'name:desc']],
    'filter visible' => [['name' => 'Acme']],
    'relation filter visible' => [['projects-title' => 'Platform']],
    'append visible accessor' => [['append' => 'display_name']],
    'search' => [['search' => 'Acme']],
]);

dataset('secret allowed', [
    'with morphTo' => [['with' => 'secretable']],
    'with morphTo then relation' => [['with' => 'secretable..project']],
    'append visible accessor' => [['append' => 'masked_name']],
]);

function assertNoLeak(string $payload): void
{
    expect($payload)->not->toContain(HiddenGuardEnvironment::LEAK);
}

it('rejects hidden references on the company API index', function (array $params): void {
    $response = $this->getJson('/api/guard-companies?'.http_build_query($params))->assertStatus(422);

    expect($response->json('message'))->toContain('is not queryable');
    assertNoLeak($response->getContent());
})->with('company leaks');

it('rejects hidden references on the company API show', function (array $params): void {
    $id = GuardCompany::query()->value('id');

    $response = $this->getJson("/api/guard-companies/{$id}?".http_build_query($params))->assertStatus(422);

    assertNoLeak($response->getContent());
})->with('company leaks');

it('rejects hidden references on the secret API (morphTo)', function (array $params): void {
    $index = $this->getJson('/api/guard-secrets?'.http_build_query($params))->assertStatus(422);
    $show = $this->getJson('/api/guard-secrets/1?'.http_build_query($params))->assertStatus(422);

    assertNoLeak($index->getContent().$show->getContent());
})->with('secret leaks');

it('rejects dotted hidden filters on repository index and show', function (string $repository, array $params): void {
    expect(fn () => $repository::index($params))->toThrow(ValidationException::class, 'is not queryable')
        ->and(fn () => $repository::show(1, $params))->toThrow(ValidationException::class, 'is not queryable');
})->with('dotted filter leaks');

it('keeps working with visible dotted filters and constraints', function (): void {
    expect(GuardCompanyRepository::index(['projects.title' => 'Platform']))->toHaveCount(1)
        ->and(GuardCompanyRepository::index(['with' => 'projects', 'projects.title' => 'Platform']))->toHaveCount(1)
        ->and(GuardSecretRepository::index(['with' => 'secretable', 'secretable.host' => 'db.acme.test']))->toHaveCount(1);
});

it('filters by the last relation of a nested path, not by the first one', function (): void {
    expect(GuardCompanyRepository::index(['projects.servers.host' => 'db.acme']))->toHaveCount(1)
        ->and(GuardCompanyRepository::index(['projects.servers.host' => 'other']))->toHaveCount(0)
        ->and(GuardSecretRepository::index(['secretable.projects.title' => 'Platform']))->toHaveCount(1)
        ->and(GuardSecretRepository::index(['secretable.projects.title' => 'other']))->toHaveCount(0);
});

it('filters by the last relation of a nested path through MCP', function (): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    $rows = fn (string $host): array => (new CrudMcpActionTool(GuardCompanyMcpResource::class, 'index'))
        ->handle(new McpRequest(['projects.servers.host' => $host]))->getStructuredContent()['data'];

    expect($rows('db.acme'))->toHaveCount(1)
        ->and($rows('other'))->toHaveCount(0);
});

it('does not apply a nested filter to a hidden column of an earlier relation', function (string $repository, string $filter, string $queried_column): void {
    expect(fn () => $repository::index([$filter => HiddenGuardEnvironment::LEAK]))->toThrow(QueryException::class, "no such column: {$queried_column}");
})->with([
    'relation → relation' => [GuardCompanyRepository::class, 'projects.servers.internal_notes', 'guard_servers.internal_notes'],
    'morphTo → relation' => [GuardSecretRepository::class, 'secretable.projects.api_token', 'guard_projects.api_token'],
]);

it('keeps working with visible fields on the company API', function (array $params): void {
    $response = $this->getJson('/api/guard-companies?'.http_build_query($params))->assertOk();

    expect($response->json())->not->toBeEmpty();
    assertNoLeak($response->getContent());
})->with('company allowed');

it('keeps working with visible fields on the secret API', function (array $params): void {
    $response = $this->getJson('/api/guard-secrets?'.http_build_query($params))->assertOk();

    expect($response->json('data'))->toHaveCount(2);
    assertNoLeak($response->getContent());
})->with('secret allowed');

it('rejects hidden references through the MCP index and show tools', function (string $resource, array $params): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));

    $reserved = ['with', 'select', 'append']; // the params show() accepts
    $has_filters = array_diff(array_keys($params), $reserved) !== [];

    // MCP show only keeps with/select/append (its validation drops the rest): other params are an index concern.
    foreach ($has_filters ? ['index'] : ['index', 'show'] as $action) {
        $arguments = $action === 'show' ? [...$params, 'id' => 1] : $params;
        $response = (new CrudMcpActionTool($resource, $action))->handle(new McpRequest($arguments));

        expect($response)->toBeInstanceOf(Response::class)
            ->and($response->isError())->toBeTrue()
            ->and((string) $response->content())->toContain('is not queryable');
        assertNoLeak((string) $response->content());
    }
})->with([
    ...array_map(fn (array $case): array => [GuardCompanyMcpResource::class, $case[0]], iterator_to_array((function () {
        yield from [
            [['select' => 'api_token']],
            [['with' => 'Secrets']],
            [['with' => 'projects.servers.SECRETS']],
            [['with' => 'projects..servers..Secrets']],
            [['select' => 'API_TOKEN']],
            [['order_by' => 'Api_Token:desc']],
            [['API_TOKEN' => 'LEAK']],
            [['append' => 'Secret_Preview']],
            [['order_by' => 'api_token:desc']],
            [['with' => 'projects..servers..secrets']],
            [['with' => 'projects.servers.secrets']],
            [['with' => 'projects.servers..secrets']],
            [['with' => 'projects..servers', 'select' => 'projects..servers.root_password']],
            [['projects.servers.root_password' => 'LEAK']],
            [['projects.servers.secrets.name' => 'ssh']],
            [['guard_companies.api_token' => 'LEAK%']],
            [['api_token' => 'LEAK']],
            [['with' => 'projects', 'projects.internal_notes' => 'LEAK']],
            [['append' => 'secret_preview']],
            [['append' => 'secretPreview']],
            [['append' => 'SecretPreview']],
            [['append' => 'secret-preview']],
            [['append' => 'secretpreview']],
            [['append' => 'display_name,secretPreview']],
            [['with' => 'projects..company', 'append' => 'projects.company.secretPreview']],
            [['with' => 'projects', 'append' => 'projects.internal_notes']],
        ];
    })())),
    ...array_map(fn (array $case): array => [GuardSecretMcpResource::class, $case[0]], [
        [['with' => 'secretable..secrets']],
        [['with' => 'secretable.secrets']],
        [['with' => 'secretable', 'select' => 'secretable.api_token']],
        [['secretable.root_password' => 'LEAK']],
        [['with' => 'secretable', 'append' => 'secretable.api_token']],
    ]),
]);

it('still serves visible data through MCP', function (): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));

    $response = (new CrudMcpActionTool(GuardCompanyMcpResource::class, 'index'))
        ->handle(new McpRequest(['with' => 'projects..servers', 'append' => 'display_name']));

    expect($response)->toBeInstanceOf(ResponseFactory::class);

    $payload = json_encode($response->getStructuredContent());

    expect($payload)->toContain('Company Acme')->toContain('db.acme.test');
    assertNoLeak((string) $payload);
});

it('does not advertise hidden relations, filters or appends in the MCP catalog', function (): void {
    $tree = ModelMcpQueryGuide::relationTree(GuardCompany::class, 3);

    expect($tree)->toHaveKey('projects')
        ->and($tree)->not->toHaveKey('secrets')
        ->and($tree['projects']['servers'] ?? [])->not->toHaveKey('secrets')
        ->and(ModelMcpQueryGuide::filterableAttributes(GuardCompany::class))->not->toContain('api_token');
});

it('does not advertise a hidden accessor declared with another naming style', function (): void {
    $model = new class extends Model
    {
        protected $appends = ['secretPreview', 'display_name'];

        protected $hidden = ['secret_preview'];
    };

    expect(ModelMcpQueryGuide::appends($model::class))->toBe(['display_name']);
});

it('refuses MCP resources that allowlist hidden fields', function (): void {
    $filterable = new class extends CrudMcpResource
    {
        public static string $model = GuardCompany::class;

        public static ?array $mcp_filterable = ['name', 'api_token'];

        public static function shouldRegister(?Authenticatable $user): bool
        {
            return true;
        }
    };

    $with = new class extends CrudMcpResource
    {
        public static string $model = GuardCompany::class;

        public static ?array $mcp_with = ['projects..servers..secrets'];

        public static function shouldRegister(?Authenticatable $user): bool
        {
            return true;
        }
    };

    expect(fn () => CrudMcpResource::toolsFrom([$filterable::class]))->toThrow(LogicException::class)
        ->and(fn () => CrudMcpResource::toolsFrom([$with::class]))->toThrow(LogicException::class);
});

it('treats fields outside $visible as hidden', function (): void {
    expect(fn () => GuardWhitelistedRepository::index(['select' => 'api_token']))->toThrow(ValidationException::class)
        ->and(GuardWhitelistedRepository::index(['select' => 'name']))->toHaveCount(1);
});

it('refuses models that declare a hidden field as searchable', function (): void {
    GuardBadSearchableRepository::index(['search' => 'x']);
})->throws(LogicException::class);

it('lets trusted internal code bypass the guard', function (): void {
    $rows = HiddenAttributeGuard::bypass(fn () => GuardCompanyRepository::index(['api_token' => HiddenGuardEnvironment::LEAK.'-company']));

    expect($rows)->toHaveCount(1)
        ->and(fn () => GuardCompanyRepository::index(['api_token' => 'x']))->toThrow(ValidationException::class);
});

dataset('nested relation notations', [
    'company double dot' => [GuardCompanyRepository::class, '/api/guard-companies', GuardCompanyMcpResource::class, 'projects..servers', 'projects.servers'],
    'company mixed' => [GuardCompanyRepository::class, '/api/guard-companies', GuardCompanyMcpResource::class, 'projects..servers..project', 'projects.servers..project'],
]);

it('loads visible nested relations identically with both notations', function (string $repository, string $url, string $resource, string $reference, string $alternative): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    $mcp = fn (string $with): string => (string) json_encode(
        (new CrudMcpActionTool($resource, 'index'))->handle(new McpRequest(['with' => $with]))->getStructuredContent()
    );

    expect($repository::index(['with' => $alternative])->toArray())->toBe($repository::index(['with' => $reference])->toArray())
        ->and($repository::show(1, ['with' => $alternative])->toArray())->toBe($repository::show(1, ['with' => $reference])->toArray())
        ->and($this->getJson("{$url}?with={$alternative}")->assertOk()->json())->toBe($this->getJson("{$url}?with={$reference}")->assertOk()->json())
        ->and($this->getJson("{$url}/1?with={$alternative}")->assertOk()->json())->toBe($this->getJson("{$url}/1?with={$reference}")->assertOk()->json())
        ->and($mcp($alternative))->toBe($mcp($reference))->toContain('db.acme.test');
})->with('nested relation notations');

it('keeps a single-dot client with when a repository callback eager loads the same root', function (string $callback_relation): void {
    $callback = function (Builder $clause) use ($callback_relation): void {
        $clause->with($callback_relation);
    };

    $from_index = GuardCompanyRepository::index(['with' => 'projects.servers'], false, $callback)->first();
    $from_show = GuardCompanyRepository::show(1, ['with' => 'projects.servers'], $callback);

    foreach ([$from_index, $from_show] as $company) {
        expect($company->projects->first()->relationLoaded('servers'))->toBeTrue();
    }
})->with(['projects', 'projects.company']);

it('keeps accepting the same MCP allowlist declarations while requests stay guarded', function (): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    $resource = new class extends CrudMcpResource
    {
        public static string $model = GuardCompany::class;

        public static string $repository = GuardCompanyRepository::class;

        public static array $authorize = ['index' => false, 'show' => false];

        public static ?array $mcp_with = [
            'projects.servers.secrets', 'projects..servers..restart', 'projects..servers..Secrets', 'dynamicProjects..servers..secrets',
        ];

        public static ?array $mcp_filterable = ['name', 'API_TOKEN'];

        public static function shouldRegister(?Authenticatable $user): bool
        {
            return true;
        }
    };

    GuardCompany::resolveRelationUsing('dynamicProjects', fn (GuardCompany $company) => $company->projects());
    GuardServer::$restarts = 0;

    expect(CrudMcpResource::toolsFrom([$resource::class]))->not->toBeEmpty();

    $index = new CrudMcpActionTool($resource::class, 'index');

    foreach ($resource::$mcp_with as $with) {
        expect((string) $index->handle(new McpRequest(['with' => $with]))->content())->toContain('is not queryable');
    }

    expect((string) $index->handle(new McpRequest(['API_TOKEN' => HiddenGuardEnvironment::LEAK]))->content())->toContain('is not queryable');

    expect(json_encode($index->handle(new McpRequest(['with' => 'projects.servers']))->getStructuredContent()))->toContain('db.acme.test')
        ->and(GuardServer::$restarts)->toBe(0);
});

it('keeps allowing hidden nested relations inside bypass', function (): void {
    $company = HiddenAttributeGuard::bypass(fn () => GuardCompanyRepository::index(['with' => 'projects.servers.secrets']))->first();

    expect($company->projects->first()->servers->first()->relationLoaded('secrets'))->toBeTrue();
});

dataset('accepted scopes', [
    'without arguments' => ['namedAcme', ['Acme']],
    'with one argument' => ['named:Globex', ['Globex']],
    'with several arguments' => ['named:Globex:Acme', ['Acme', 'Globex']],
    'several combined' => ['namedAcme,named:Acme', ['Acme']],
    'several combined, excluding each other' => ['namedAcme,named:Globex', []],
]);

dataset('rejected scopes', [
    'query builder method' => ['latest'],
    'query builder method with argument' => ['orderByDesc:name'],
    'builder method' => ['withoutGlobalScopes'],
    'unknown name' => ['doesNotExist'],
    'after a valid scope' => ['namedAcme,latest'],
]);

function handleCompanyScopes(string $scopes): Response|ResponseFactory
{
    return (new CrudMcpActionTool(GuardCompanyMcpResource::class, 'index'))->handle(new McpRequest(['scopes' => $scopes]));
}

function expectScopesToReturn(string $scopes, array $expected_names): void
{
    GuardCompany::query()->create(['name' => 'Globex']);
    test()->actingAs(new ChallengeUser(['id' => 1]));

    expect(GuardCompanyRepository::index(['scopes' => $scopes])->pluck('name')->all())->toBe($expected_names)
        ->and(test()->getJson('/api/guard-companies?scopes='.$scopes)->assertOk()->json('data.*.name'))->toBe($expected_names)
        ->and(array_column(handleCompanyScopes($scopes)->getStructuredContent()['data'], 'name'))->toBe($expected_names);
}

it('runs local scopes over the repository, HTTP and MCP', function (string $scopes, array $expected_names): void {
    expectScopesToReturn($scopes, $expected_names);
})->with('accepted scopes');

it('runs scopes declared with the Scope attribute', function (): void {
    expectScopesToReturn('startingWith:Glo', ['Globex']);
})->skip(! class_exists(Scope::class), 'Scope attribute not available in this Laravel version');

it('rejects names that are not local scopes', function (string $scopes): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));

    expect(fn () => GuardCompanyRepository::index(['scopes' => $scopes]))->toThrow(ValidationException::class, 'is not available')
        ->and(fn () => HiddenAttributeGuard::bypass(fn () => GuardCompanyRepository::index(['scopes' => $scopes])))->toThrow(ValidationException::class, 'is not available');

    $this->getJson('/api/guard-companies?scopes='.$scopes)->assertStatus(422)->assertJsonValidationErrors('scopes');

    $response = handleCompanyScopes($scopes);

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->isError())->toBeTrue()
        ->and((string) $response->content())->toContain('is not available');
})->with('rejected scopes');

it('applies a scope injected by a controller callback together with a client scope', function (): void {
    GuardCompany::query()->create(['name' => 'Globex']);

    expect($this->getJson('/api/guard-restricted-companies?scopes=named:Globex:Acme')->assertOk()->json('data.*.name'))->toBe(['Acme'])
        ->and($this->getJson('/api/guard-restricted-companies?scopes=named:Globex')->assertOk()->json('data'))->toBe([]);
});

it('matches case variants against $visible', function (): void {
    expect(fn () => GuardWhitelistedRepository::index(['select' => 'API_TOKEN']))->toThrow(ValidationException::class)
        ->and(fn () => GuardWhitelistedRepository::show(1, ['order_by' => 'Api_Token']))->toThrow(ValidationException::class)
        ->and(GuardWhitelistedRepository::index(['select' => 'NAME']))->toHaveCount(1);
});

it('keeps working with case variants of visible relations', function (string $with): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));

    $response = (new CrudMcpActionTool(GuardCompanyMcpResource::class, 'show'))->handle(new McpRequest(['id' => 1, 'with' => $with]));

    expect(GuardCompanyRepository::index(['with' => $with]))->toHaveCount(1)
        ->and((string) json_encode($response->getStructuredContent()))->toContain('db.acme.test')
        ->and($this->getJson("/api/guard-companies/1?with={$with}")->assertOk()->getContent())->toContain('db.acme.test');
})->with(['Projects..Servers', 'PROJECTS.servers']);

it('keeps ignoring a double-dot step that no type of a morphTo has', function (): void {
    $response = $this->getJson('/api/guard-secrets?with=secretable..nothing')->assertOk();

    expect($response->json('data.*.secretable.id'))->toHaveCount(2)
        ->and(GuardSecretRepository::show(1, ['with' => 'secretable..nothing'])->relationLoaded('secretable'))->toBeTrue();
});

it('rejects unresolved steps after a morphTo', function (array $params): void {
    $this->getJson('/api/guard-secrets?'.http_build_query($params))->assertStatus(422);

    expect(fn () => GuardSecretRepository::show(1, $params))->toThrow(ValidationException::class, 'is not queryable');
})->with([
    'single dot' => [['with' => 'secretable.nothing']],
    'after a resolved step' => [['with' => 'secretable..project..nothing']],
    'relation filter' => [['secretable-nothing-id' => '1']],
]);

it('never passes a non-relation method of a loaded morph type to Eloquent', function (): void {
    GuardServer::$restarts = 0;

    $secrets = HiddenAttributeGuard::bypass(fn () => GuardSecretRepository::index(['with' => 'secretable..restart']));

    expect($secrets->first()->relationLoaded('secretable'))->toBeTrue()
        ->and(GuardServer::$restarts)->toBe(0);
});

it('walks dynamic relations and keeps checking their descendants', function (array $params): void {
    GuardCompany::resolveRelationUsing('dynamicProjects', fn (GuardCompany $company) => $company->hasMany(GuardProject::class, 'company_id'));

    expect(GuardCompanyRepository::show(1, ['with' => 'dynamicProjects..servers'])->dynamicProjects->first()->relationLoaded('servers'))->toBeTrue()
        ->and(fn () => GuardCompanyRepository::index($params))->toThrow(ValidationException::class, 'is not queryable')
        ->and(fn () => GuardCompanyRepository::show(1, $params))->toThrow(ValidationException::class, 'is not queryable');
})->with([
    'hidden relation, double dot' => [['with' => 'dynamicProjects..servers..secrets']],
    'hidden relation, single dot' => [['with' => 'dynamicProjects.servers.secrets']],
    'hidden column filter' => [['dynamicProjects.internal_notes' => 'LEAK']],
    'unresolved descendant' => [['with' => 'dynamicProjects..nothing']],
]);

it('loads every level of a single-dot group after a morphTo on the types that have it', function (): void {
    $params = ['with' => 'secretable..projects.servers'];
    $company_of = fn ($secrets) => $secrets->firstWhere('name', 'bank')->secretable;

    expect($company_of(GuardSecretRepository::index($params))->projects->first()->relationLoaded('servers'))->toBeTrue()
        ->and(GuardSecretRepository::show(2, $params)->secretable->projects->first()->relationLoaded('servers'))->toBeTrue()
        ->and(GuardSecretRepository::show(1, $params)->relationLoaded('secretable'))->toBeTrue();

    $this->getJson('/api/guard-secrets/2?with=secretable..projects.servers')->assertOk()->assertJsonPath('secretable.projects.0.servers.0.host', 'db.acme.test');
});
