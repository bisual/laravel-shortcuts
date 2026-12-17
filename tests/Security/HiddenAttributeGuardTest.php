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
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardSecretMcpResource;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardSecretRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardWhitelistedRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\HiddenGuardEnvironment;
use Illuminate\Contracts\Auth\Authenticatable;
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
    'select hidden column among others' => [['select' => 'name|api_token']],
    'select qualified hidden column' => [['select' => 'id|guard_companies.api_token as t']],
    'order by hidden column' => [['order_by' => 'api_token:desc']],
    'order by hidden column, second order' => [['order_by' => 'name:asc,api_token:desc']],
    'filter hidden column' => [['api_token' => HiddenGuardEnvironment::LEAK]],
    'filter json path of hidden column' => [['api_token->value' => 'x']],
    'with hidden relation' => [['with' => 'secrets']],
    'with hidden relation at level 3' => [['with' => 'projects..servers..secrets']],
    'with hidden relation behind a visible one' => [['with' => 'projects,projects..servers..secrets']],
    'select hidden column of nested relation' => [['with' => 'projects..servers', 'select' => 'projects..servers.root_password']],
    'select hidden column of relation' => [['with' => 'projects', 'select' => 'projects.title|internal_notes']],
    'order by hidden column of relation' => [['with' => 'projects', 'order_by' => 'projects.internal_notes:asc']],
    'relation filter on hidden column (dash)' => [['projects-internal_notes' => 'LEAK']],
    'append hidden accessor' => [['append' => 'secret_preview']],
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
    'filter hidden root column' => [['password' => HiddenGuardEnvironment::LEAK.'-ssh']],
    'with hidden relation behind morphTo' => [['with' => 'secretable..secrets']],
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
            [['order_by' => 'api_token:desc']],
            [['with' => 'projects..servers..secrets']],
            [['with' => 'projects..servers', 'select' => 'projects..servers.root_password']],
            [['projects.servers.root_password' => 'LEAK']],
            [['projects.servers.secrets.name' => 'ssh']],
            [['guard_companies.api_token' => 'LEAK%']],
            [['api_token' => 'LEAK']],
            [['with' => 'projects', 'projects.internal_notes' => 'LEAK']],
            [['append' => 'secret_preview']],
            [['with' => 'projects', 'append' => 'projects.internal_notes']],
        ];
    })())),
    ...array_map(fn (array $case): array => [GuardSecretMcpResource::class, $case[0]], [
        [['with' => 'secretable..secrets']],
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
