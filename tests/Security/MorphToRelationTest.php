<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\Mcp\CrudMcpActionTool;
use Bisual\LaravelShortcuts\Tests\Fixtures\ChallengeUser;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardDocument;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardDrawer;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardFolder;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardFolderOwnerRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardNote;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardNotebookMcpResource;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardNotebookRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardNoteMcpResource;
use Bisual\LaravelShortcuts\Tests\Fixtures\GuardNoteRepository;
use Bisual\LaravelShortcuts\Tests\Fixtures\MorphChainEnvironment;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

require_once __DIR__.'/../Fixtures/MorphChainEnvironment.php';

beforeEach(function (): void {
    MorphChainEnvironment::setUp();
});

afterEach(function (): void {
    Relation::morphMap([], false);
});

dataset('names another type would execute', [
    'builder method' => ['latest'],
    'named scope' => ['recent'],
    'dynamic where' => ['whereArchived'],
    'through a model method' => ['throughRestart'],
    'global builder macro' => ['guardGlobalMacro'],
    'query builder macro' => ['guardQueryMacro'],
    'local macro' => ['onlyTrashed'],
    'custom builder method' => ['archive'],
]);

function handleMorphChain(string $resource, string $action, array $params): Response|ResponseFactory
{
    test()->actingAs(new ChallengeUser(['id' => 1]));

    return (new CrudMcpActionTool($resource, $action))->handle(new McpRequest($params));
}

function expectNotLoadable(string $with): void
{
    foreach (['index' => [], 'show' => ['id' => 1]] as $action => $params) {
        expect((string) handleMorphChain(GuardNoteMcpResource::class, $action, [...$params, 'with' => $with])->content())->toContain('is not queryable');
    }

    expect(fn () => GuardNoteRepository::index(['with' => $with]))->toThrow(ValidationException::class, 'is not queryable')
        ->and(fn () => GuardNoteRepository::show(1, ['with' => $with]))->toThrow(ValidationException::class, 'is not queryable');

    test()->getJson("/api/guard-notes?with={$with}")->assertStatus(422);
    test()->getJson("/api/guard-notes/3?with={$with}")->assertStatus(422);

    expect(GuardDocument::$executions)->toBe(0);
}

it('rejects a single-dot name that another morph type would forward', function (string $name): void {
    expectNotLoadable("subject.{$name}");
})->with('names another type would execute');

it('filters through a nested name only on the morph types that have it', function (string $name): void {
    expect(GuardNotebookRepository::index(["notes.subject.{$name}.name" => 'owner']))->toHaveCount(1)
        ->and(GuardNotebookRepository::index(["notes.subject.{$name}.name" => 'nobody']))->toHaveCount(0)
        ->and(GuardNoteRepository::index(["subject.{$name}.name" => 'owner'])->pluck('id')->all())->toBe([1, 2])
        ->and(handleMorphChain(GuardNotebookMcpResource::class, 'index', ["notes.subject.{$name}.name" => 'owner'])->getStructuredContent()['data'])->toHaveCount(1)
        ->and(array_column(handleMorphChain(GuardNoteMcpResource::class, 'index', ["subject.{$name}.name" => 'owner'])->getStructuredContent()['data'], 'id'))->toBe([1, 2])
        ->and(GuardDocument::$executions)->toBe(0);
})->with('names another type would execute');

it('filters through several morph types without running a step on another model', function (): void {
    expect(GuardNoteRepository::index(['subject.owner.name' => 'owner']))->toHaveCount(3)
        ->and(GuardNotebookRepository::index(['notes.subject.owner.name' => 'owner']))->toHaveCount(1)
        ->and(GuardNotebookRepository::index(['notes.subject.owner.name' => 'nobody']))->toHaveCount(0)
        ->and(GuardDocument::$executions)->toBe(0);
});

it('filters a self-referencing relation by the related row', function (): void {
    expect(GuardNoteRepository::index(['subject.recent.latest.name' => 'mentor'])->pluck('id')->all())->toBe([1, 2])
        ->and(GuardNoteRepository::index(['subject.recent.latest.name' => 'owner']))->toHaveCount(0)
        ->and(GuardFolderOwnerRepository::index(['latest.name' => 'mentor'])->pluck('id')->all())->toBe([1])
        ->and(GuardFolderOwnerRepository::index(['latest.name' => 'owner']))->toHaveCount(0);
});

it('matches nothing when no morph type with rows has the nested relation', function (): void {
    GuardNote::query()->where('subject_type', GuardFolder::class)->delete();
    Relation::morphMap(['guard_folder' => GuardFolder::class]);

    expect(GuardNoteRepository::index(['subject.container.id' => 1]))->toHaveCount(0);
});

it('keeps loading that name with a double dot, only on the types that have it', function (string $name): void {
    $subjects = GuardNoteRepository::index(['with' => "subject..{$name}"])->pluck('subject');

    expect($subjects[0]->relationLoaded($name))->toBeTrue()
        ->and($subjects[2]->relationLoaded($name))->toBeFalse()
        ->and(GuardDocument::$executions)->toBe(0);
})->with('names another type would execute');

it('rejects a forwarded name below the first step after a morphTo', function (string $with): void {
    expectNotLoadable($with);
})->with(['subject..owner..latest', 'subject..owner.latest', 'subject.owner.latest']);

it('does not ignore a step when only some candidates resolve the previous one as a morphTo', function (): void {
    expectNotLoadable('subject..target..nothing');
});

it('keeps loading a single-dot name when types without rows lack it', function (): void {
    Relation::morphMap(['guard_unused_subject' => GuardDrawer::class]);

    $subjects = GuardNoteRepository::index(['with' => 'subject.owner'])->pluck('subject');

    expect($subjects->every(fn ($subject): bool => $subject->relationLoaded('owner')))->toBeTrue();
    $this->getJson('/api/guard-notes/1?with=subject.owner')->assertOk()->assertJsonPath('subject.owner.name', 'owner');
});

it('filters each step of two consecutive morphTo relations by type', function (): void {
    $containers = GuardNoteRepository::index(['with' => 'subject..container..owner'])
        ->pluck('subject')
        ->filter(fn ($subject): bool => $subject instanceof GuardFolder)
        ->map(fn (GuardFolder $folder) => $folder->container)
        ->values();

    expect($containers[0]->relationLoaded('owner'))->toBeTrue()
        ->and($containers[1]->relationLoaded('owner'))->toBeFalse()
        ->and(GuardNoteRepository::show(1, ['with' => 'subject..container..owner'])->subject->container->relationLoaded('owner'))->toBeTrue()
        ->and(GuardNoteRepository::show(2, ['with' => 'subject..container..owner'])->subject->relationLoaded('container'))->toBeTrue();

    expect(handleMorphChain(GuardNoteMcpResource::class, 'index', ['with' => 'subject..container..owner'])->getStructuredContent()['data'][0]['subject']['container']['owner']['name'])->toBe('owner')
        ->and(handleMorphChain(GuardNoteMcpResource::class, 'show', ['id' => 1, 'with' => 'subject..container..owner'])->getStructuredContent()['subject']['container']['owner']['name'])->toBe('owner');

    $this->getJson('/api/guard-notes?with=subject..container..owner')->assertOk()->assertJsonPath('data.0.subject.container.owner.name', 'owner');
    $this->getJson('/api/guard-notes/1?with=subject..container..owner')->assertOk()->assertJsonPath('subject.container.owner.name', 'owner');
    $this->getJson('/api/guard-notes/2?with=subject..container..owner')->assertOk();
});
