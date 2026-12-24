<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\Mcp\CrudMcpActionTool;
use Bisual\LaravelShortcuts\Mcp\ModelMcpQueryGuide;
use Bisual\LaravelShortcuts\Security\RelationMethod;
use Bisual\LaravelShortcuts\Tests\Fixtures\ChallengeUser;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardLoop;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardShapes;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardWorkspace;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardWorkspaceMcpResource;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardWorkspaceRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\RelationMethodEnvironment;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

require_once __DIR__.'/../Fixtures/RelationMethodEnvironment.php';

beforeEach(function (): void {
    RelationMethodEnvironment::setUp();
});

dataset('methods that are not relations', [
    'launch', 'purge', 'spawn', 'seedTask', 'rebuild', 'save', 'push',
    'fetchedItems', 'archivedItem', 'hasItems', 'elsewhereItems',
]);

dataset('all rejected names', [
    'launch', 'purge', 'spawn', 'seedTask', 'rebuild', 'save', 'push',
    'fetchedItems', 'archivedItem', 'hasItems', 'elsewhereItems',
    'truncate', 'latest', 'throughPurge', 'throughTasks', 'nothing',
]);

/**
 * Shapes where the name would reach Eloquent. Dotted filter keys do not survive HTTP query parsing.
 *
 * @return list<array<string, string>>
 */
function paramsForwardingName(string $name): array
{
    return [
        ['with' => $name],
        ['with' => "tasks..{$name}"],
        ['with' => "tasks.{$name}"],
        ["tasks-{$name}-id" => '1'],
    ];
}

/**
 * Building a tool generates its catalog: counters start before it.
 *
 * @return array{0: CrudMcpActionTool, 1: CrudMcpActionTool, 2: int}
 */
function workspaceTools(): array
{
    GuardWorkspace::$invocations = 0;
    $index = new CrudMcpActionTool(GuardWorkspaceMcpResource::class, 'index');
    $show = new CrudMcpActionTool(GuardWorkspaceMcpResource::class, 'show');

    return [$index, $show, GuardWorkspace::query()->count()];
}

function expectNothingInvoked(int $expected_rows = 2): void
{
    expect(GuardWorkspace::$invocations)->toBe(0)
        ->and(GuardWorkspace::query()->count())->toBe($expected_rows);
}

function expectMcpError(Response|ResponseFactory $response, string $message): void
{
    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->isError())->toBeTrue()
        ->and((string) $response->content())->toContain($message);
}

it('discovers for the MCP catalog only what with accepts, without running other methods', function (): void {
    $rows = GuardWorkspace::query()->count();
    GuardWorkspace::$invocations = 0;

    $discovered = array_keys(ModelMcpQueryGuide::relationTree(GuardWorkspace::class, 1));

    expect($discovered)->toContain('tasks', 'items', 'mainItem', 'managers', 'inheritedItems', 'unionItems', 'variableItem', 'filteredItems', 'taggedItems')
        ->not->toContain('launch', 'purge', 'spawn', 'seedTask', 'fetchedItems', 'archivedItem', 'hasItems', 'elsewhereItems');
    expectNothingInvoked($rows);

    foreach ($discovered as $relation) {
        expect(GuardWorkspaceRepository::show(1, ['with' => $relation])->relationLoaded($relation))->toBeTrue();
    }
});

it('rejects names that would reach Eloquent without running them', function (string $name): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    [$index, $show, $rows] = workspaceTools();

    foreach ([...paramsForwardingName($name), ["tasks.{$name}.id" => '1']] as $params) {
        expect(fn () => GuardWorkspaceRepository::index($params))->toThrow(ValidationException::class, 'is not queryable')
            ->and(fn () => GuardWorkspaceRepository::show(1, $params))->toThrow(ValidationException::class, 'is not queryable');

        expectMcpError($index->handle(new McpRequest($params)), 'is not queryable');
    }

    foreach (paramsForwardingName($name) as $params) {
        $this->getJson('/api/guard-workspaces?'.http_build_query($params))->assertStatus(422);
        $this->getJson('/api/guard-workspaces/1?'.http_build_query($params))->assertStatus(422);
    }

    expectMcpError($show->handle(new McpRequest(['id' => 1, 'with' => $name])), 'is not queryable');
    expectNothingInvoked($rows);
})->with('all rejected names');

it('rejects select, order_by and append through a method that is not a relation', function (string $name): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    [$index, , $rows] = workspaceTools();

    foreach (['select', 'order_by', 'append'] as $param) {
        $params = [$param => "{$name}.id"];

        expect(fn () => GuardWorkspaceRepository::index($params))->toThrow(ValidationException::class, 'is not queryable');
        $this->getJson('/api/guard-workspaces?'.http_build_query($params))->assertStatus(422);
        expectMcpError($index->handle(new McpRequest($params)), 'is not queryable');
    }

    expectNothingInvoked($rows);
})->with('methods that are not relations');

it('treats a filter starting with a name that is not a relation as a column', function (string $name): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    [$index, , $rows] = workspaceTools();

    expect(fn () => GuardWorkspaceRepository::index(["{$name}.id" => '1']))->toThrow(QueryException::class);
    $this->getJson("/api/guard-workspaces?{$name}-id=1")->assertOk();
    expect($index->handle(new McpRequest(["{$name}.id" => '1'])))->toBeInstanceOf(Response::class);

    expectNothingInvoked($rows);
})->with('all rejected names');

it('keeps the rows when destructive builder names are requested', function (string $name): void {
    $this->getJson("/api/guard-workspaces?with={$name}")->assertStatus(422);
    $this->getJson("/api/guard-workspaces?with=tasks..{$name}")->assertStatus(422);

    expect(fn () => GuardWorkspaceRepository::index(["tasks.{$name}.id" => '1']))->toThrow(ValidationException::class)
        ->and(GuardWorkspace::query()->count())->toBe(2);
})->with(['truncate', 'delete', 'forceDelete']);

it('does not treat delegation loops as relations', function (): void {
    expect(RelationMethod::isRelation(new GuardLoop, 'firstLoop'))->toBeFalse()
        ->and(RelationMethod::isRelation(new GuardLoop, 'secondLoop'))->toBeFalse();
});

it('recognises untyped methods by what they return', function (string $method, bool $is_relation): void {
    expect(RelationMethod::isRelation(new GuardShapes, $method))->toBe($is_relation);
})->with([
    ['softDeleted', true],
    ['constrained', true],
    ['through_has', true],
    ['fetched', false],
    ['createsRecords', false],
    ['restoresRecords', false],
    ['higherOrder', false],
    ['chainedProperty', false],
    ['reassigned', false],
    ['elseReturn', false],
    ['earlyReturnOnly', false],
    ['closureReturn', false],
    ['otherObject', false],
    ['variableChain', true],
    ['whenFilters', true],
    ['unlessScopes', true],
    ['fromTable', true],
    ['tunedQuery', true],
    ['relationOrCollection', true],
    ['whenCounts', false],
    ['unlessCreates', false],
    ['nestedWhenDeletes', false],
    ['whenNullsafeCounts', false],
    ['whenDynamicCall', false],
    ['savepoint', false],
    ['existenceQuery', false],
    ['variableChainFetches', false],
    ['collectionOrRelation', false],
]);

it('does not run an action that shares a line with a relation', function (): void {
    $reserved_path = tempnam(sys_get_temp_dir(), 'relation');
    $path = $reserved_path.'.php';
    file_put_contents($path, <<<'PHP'
    <?php
    final class GuardSameLine extends Illuminate\Database\Eloquent\Model
    {
        public static int $runs = 0;
        public function items() { return $this->hasMany(self::class); } public function act() { self::$runs++; return 1; } public function other() { return $this->items(); }
    }
    PHP);
    require $path;

    try {
        expect(RelationMethod::isRelation(new GuardSameLine, 'items'))->toBeTrue()
            ->and(RelationMethod::isRelation(new GuardSameLine, 'other'))->toBeTrue()
            ->and(RelationMethod::resolve(new GuardSameLine, 'act'))->toBeNull()
            ->and(GuardSameLine::$runs)->toBe(0);
    } finally {
        unlink($path);
        unlink($reserved_path);
    }
});

it('keeps loading and filtering through legitimate relations', function (string $relation, string $column, string $value): void {
    $this->actingAs(new ChallengeUser(['id' => 1]));
    $key = Str::snake($relation);

    $record = GuardWorkspaceRepository::show(1, ['with' => $relation]);

    expect($record->relationLoaded($relation))->toBeTrue()
        ->and($record->getRelation($relation))->not->toBeEmpty()
        ->and(GuardWorkspaceRepository::index(["{$relation}.{$column}" => $value])->pluck('id')->all())->toBe([1])
        ->and($this->getJson("/api/guard-workspaces/1?with={$relation}")->assertOk()->json($key))->not->toBeEmpty()
        ->and($this->getJson("/api/guard-workspaces?{$relation}-{$column}={$value}")->assertOk()->json('data.*.id'))->toBe([1])
        ->and((new CrudMcpActionTool(GuardWorkspaceMcpResource::class, 'show'))->handle(new McpRequest(['id' => 1, 'with' => $relation]))->getStructuredContent()[$key])->not->toBeEmpty();
})->with([
    'factory' => ['items', 'name', 'picture'],
    'belongs to' => ['mainItem', 'name', 'picture'],
    'delegated to a scope' => ['boardItems', 'name', 'picture'],
    'delegated to chained scopes' => ['managers', 'name', 'picture'],
    'delegated with a constraint' => ['pictures', 'name', 'picture'],
    'preceded by comments' => ['commentedItems', 'name', 'picture'],
    'multiline chain' => ['multilineItems', 'name', 'picture'],
    'name and scope starting like a write verb' => ['createdItems', 'name', 'picture'],
    'nullable return type' => ['nullableItems', 'name', 'picture'],
    'union return type' => ['unionItems', 'name', 'picture'],
    'contract return type' => ['contractItems', 'name', 'picture'],
    'trait relation' => ['notifications', 'type', 'synthetic'],
    'delegated trait relation' => ['unreadNotifications', 'type', 'synthetic'],
    'parent delegate' => ['inheritedItems', 'name', 'picture'],
    'protected delegate with arguments' => ['protectedDelegateItems', 'name', 'picture'],
    'statements then a scope' => ['scopedByDate', 'name', 'picture'],
    'null coalescing' => ['coalescedItem', 'name', 'picture'],
    'returned variable' => ['variableItem', 'name', 'picture'],
    'chain on a returned variable' => ['filteredItems', 'name', 'picture'],
    'interpolated string and heredoc' => ['interpolatedItems', 'name', 'picture'],
    'latest of many' => ['latestItem', 'name', 'picture'],
    'belongs to many with pivot' => ['taggedItems', 'name', 'picture'],
    'dynamic relation' => ['dynamicItems', 'name', 'picture'],
]);

it('still filters by a column named like a method that is not a relation', function (): void {
    expect(GuardWorkspaceRepository::index(['launch' => 'ready']))->toHaveCount(1)
        ->and($this->getJson('/api/guard-workspaces?launch=ready')->assertOk()->json('data'))->toHaveCount(1);

    expectNothingInvoked();
});
