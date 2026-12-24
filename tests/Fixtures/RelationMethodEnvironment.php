<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Tests\Fixtures;

use Bisual\LaravelShortcuts\CrudController;
use Bisual\LaravelShortcuts\CrudRepository;
use Bisual\LaravelShortcuts\Mcp\CrudMcpResource;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Self-referencing model mixing untyped relations with methods that must never run from a request.
 */
abstract class GuardWorkspaceBase extends Model
{
    public function inheritedItems()
    {
        return $this->hasMany(GuardItem::class, 'workspace_id');
    }
}

final class GuardWorkspace extends GuardWorkspaceBase
{
    use Notifiable;

    public static int $invocations = 0;

    protected $table = 'guard_workspaces';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::saving(function (): void {
            self::$invocations++;
        });
        self::deleting(function (): void {
            self::$invocations++;
        });
    }

    public function tasks()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function items()
    {
        return $this->hasMany(GuardItem::class, 'workspace_id');
    }

    public function mainItem()
    {
        return $this->belongsTo(GuardItem::class, 'main_item_id');
    }

    public function boardItems()
    {
        return $this->items()->onBoard();
    }

    public function managers()
    {
        return $this->items()->onBoard()->accountManager();
    }

    public function pictures()
    {
        return $this->items()->where('name', 'picture');
    }

    public function commentedItems()
    {
        // Never call delete() or save() here.
        /* return $this->update(); */
        return $this->items()->where('name', '!=', 'update(');
    }

    public function multilineItems()
    {
        return $this
            ->hasMany(GuardItem::class, 'workspace_id')
            ->where('board', 'main');
    }

    public function createdItems()
    {
        return $this->hasMany(GuardItem::class, 'workspace_id')->createdBy();
    }

    public function nullableItems(): ?HasMany
    {
        return $this->items();
    }

    public function unionItems(): HasMany|BelongsTo
    {
        return $this->items();
    }

    public function contractItems(): BuilderContract
    {
        return $this->items();
    }

    public function inheritedItems()
    {
        return parent::inheritedItems()->where('name', 'picture');
    }

    public function protectedDelegateItems()
    {
        return $this->itemsOnBoard('main');
    }

    protected function itemsOnBoard(string $board)
    {
        return $this->items()->where('board', $board);
    }

    public function scopedByDate()
    {
        $date = max($this->created_at, now()->subYear());

        if ($date === null) {
            $date = min(now(), now()->subYear());
        }

        return $this->hasOne(GuardItem::class, 'workspace_id')->activeFromDate($date);
    }

    public function coalescedItem()
    {
        return $this->belongsTo(GuardItem::class, 'main_item_id') ?? $this->belongsTo(GuardItem::class, 'parent_id');
    }

    public function variableItem()
    {
        $relation = $this->belongsTo(GuardItem::class, 'main_item_id');

        if ($this->name === 'nobody') {
            $relation->whereRaw('1 = 0');
        }

        return $relation;
    }

    public function interpolatedItems()
    {
        $board = "{$this->getTable()} } delete()";
        $text = <<<SQL
        {$board} ; return \$this->launch();
        SQL;

        return $this->items()->where('name', '!=', $text);
    }

    public function filteredItems()
    {
        $items = $this->hasMany(GuardItem::class, 'workspace_id');

        return $items->where('name', 'picture');
    }

    public function latestItem()
    {
        return $this->hasOne(GuardItem::class, 'workspace_id')->latestOfMany();
    }

    public function taggedItems()
    {
        return $this->belongsToMany(GuardItem::class, 'guard_item_workspace', 'workspace_id', 'item_id')
            ->withTimestamps()
            ->withPivot('note')
            ->orderByDesc('guard_items.id');
    }

    public function fetchedItems()
    {
        self::$invocations++;

        return $this->items()->get();
    }

    public function archivedItem()
    {
        self::$invocations++;

        return $this->items()->firstOrFail()->archive();
    }

    public function hasItems()
    {
        self::$invocations++;

        return $this->items()->count() > 0;
    }

    public function elsewhereItems()
    {
        self::$invocations++;
        $items = $this->hasMany(GuardItem::class, 'workspace_id');

        return $items->count();
    }

    public function launch()
    {
        self::$invocations++;

        return true;
    }

    public function purge(): void
    {
        self::$invocations++;
    }

    public function spawn()
    {
        return $this->tasks()->create(['name' => 'spawned', 'board' => (string) self::$invocations++]);
    }

    public function seedTask()
    {
        self::$invocations++;

        return $this->hasMany(self::class, 'parent_id')->firstOrCreate(['name' => 'seeded']);
    }

    public static function rebuild()
    {
        self::$invocations++;
    }

    public function assign(string $name)
    {
        self::$invocations++;

        return $this->hasMany(self::class, 'parent_id');
    }
}

final class GuardItem extends Model
{
    protected $table = 'guard_items';

    protected $guarded = [];

    public function scopeOnBoard(Builder $query): void
    {
        $query->where('board', 'main');
    }

    public function scopeAccountManager(Builder $query): void
    {
        $query->where('role', 'manager');
    }

    public function scopeCreatedBy(Builder $query): void
    {
        $query->whereNotNull('name');
    }

    public function scopeActiveFromDate(Builder $query): void
    {
        $query->whereNotNull('created_at');
    }
}

/** Only inspected, never invoked. */
final class GuardShapes extends Model
{
    public function variableChain()
    {
        $items = $this->hasMany(self::class);

        return $items->where('a', 'b')->latest();
    }

    public function whenFilters()
    {
        return $this->hasMany(self::class)->when(true, fn ($query) => $query->where('a', 'b'));
    }

    public function unlessScopes()
    {
        return $this->hasMany(self::class)->unless(false, function ($query): void {
            $query->whereNull('a')->recentOnes();
        });
    }

    public function fromTable()
    {
        return $this->hasMany(self::class)->from('a')->fromSub('select 1', 'b')->fromRaw('c');
    }

    public function tunedQuery()
    {
        return $this->hasMany(self::class)->useWritePdo()->timeout(1)->beforeQuery(fn () => null)->afterQuery(fn () => null);
    }

    public function whenCounts()
    {
        return $this->hasMany(self::class)->when(true, fn ($query) => $query->count());
    }

    public function unlessCreates()
    {
        return $this->hasMany(self::class)->unless(false, function ($query): void {
            $query->create([]);
        });
    }

    public function nestedWhenDeletes()
    {
        return $this->hasMany(self::class)->when(true, fn ($query) => $query->when(true, fn ($inner) => $inner->delete()));
    }

    public function whenNullsafeCounts()
    {
        return $this->hasMany(self::class)->when(true, fn ($query) => $query?->count());
    }

    public function whenDynamicCall()
    {
        return $this->hasMany(self::class)->when(true, fn ($query) => $query->{'count'}());
    }

    public function savepoint()
    {
        return $this->hasMany(self::class)->withSavepointIfNeeded(fn () => null);
    }

    public function existenceQuery()
    {
        return $this->hasMany(self::class)->getRelationExistenceQueryForSelfJoin();
    }

    public function variableChainFetches()
    {
        $items = $this->hasMany(self::class);

        return $items->where('a', 'b')->get();
    }

    public function relationOrCollection(): HasMany|Collection
    {
        return $this->hasMany(self::class);
    }

    public function collectionOrRelation(): HasMany|Collection
    {
        return $this->hasMany(self::class)->get();
    }

    public function softDeleted()
    {
        return $this->belongsTo(self::class)->withTrashed();
    }

    public function constrained()
    {
        return $this->hasMany(self::class)->with('owner')->whereHas('owner')->whereColumn('a', 'b')->whereNull('c')
            ->orWhere('d', 1)->orderByRaw('1')->latest()->ofMany('id', 'max')->using(self::class)->whereIn('e', [1]);
    }

    public function owner()
    {
        return $this->belongsTo(self::class);
    }

    public function through_has()
    {
        return $this->through('owner')->has('owner');
    }

    public function fetched()
    {
        return $this->hasMany(self::class)->get();
    }

    public function createsRecords()
    {
        return $this->hasMany(self::class)->create([]);
    }

    public function restoresRecords()
    {
        return $this->hasMany(self::class)->restore();
    }

    public function higherOrder()
    {
        return $this->hasMany(self::class)->get()->each->delete();
    }

    public function chainedProperty()
    {
        return $this->hasMany(self::class)->first;
    }

    public function reassigned()
    {
        $relation = $this->hasMany(self::class);
        $relation = $relation->get();

        return $relation;
    }

    public function elseReturn()
    {
        if ($this->exists) {
            return null;
        } else {
            return $this->hasMany(self::class);
        }
    }

    public function earlyReturnOnly()
    {
        if ($this->exists) {
            return $this->hasMany(self::class);
        }
    }

    public function closureReturn()
    {
        return tap(1, function () {
            return $this->hasMany(self::class);
        });
    }

    public function otherObject()
    {
        return $this->owner->hasMany(self::class);
    }
}

/** Kept apart: these methods recurse forever if invoked. */
final class GuardLoop extends Model
{
    public function firstLoop()
    {
        return $this->secondLoop();
    }

    public function secondLoop()
    {
        return $this->firstLoop();
    }
}

/** @extends CrudRepository<GuardWorkspace> */
final class GuardWorkspaceRepository extends CrudRepository
{
    public static $model = GuardWorkspace::class;
}

/** @extends CrudController<GuardWorkspace, GuardWorkspaceRepository> */
final class GuardWorkspaceController extends CrudController
{
    public static $repository = GuardWorkspaceRepository::class;

    public static $model = GuardWorkspace::class;

    public static array $authorize = ['index' => false, 'show' => false, 'store' => false, 'update' => false, 'destroy' => false];
}

/** @extends CrudMcpResource<GuardWorkspace, GuardWorkspaceRepository> */
final class GuardWorkspaceMcpResource extends CrudMcpResource
{
    public static string $model = GuardWorkspace::class;

    public static string $repository = GuardWorkspaceRepository::class;

    public static ?array $only = ['index', 'show'];

    public static array $authorize = ['index' => false, 'show' => false];

    public static function shouldRegister(?Authenticatable $user): bool
    {
        return true;
    }
}

final class RelationMethodEnvironment
{
    public static function setUp(): void
    {
        Schema::create('guard_workspaces', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_id')->nullable();
            $table->foreignId('main_item_id')->nullable();
            $table->string('name');
            $table->string('board')->nullable();
            $table->string('launch')->nullable();
            $table->timestamps();
        });

        Schema::create('guard_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id');
            $table->string('name');
            $table->string('board')->nullable();
            $table->string('role')->nullable();
            $table->timestamps();
        });

        Schema::create('guard_item_workspace', function (Blueprint $table): void {
            $table->foreignId('workspace_id');
            $table->foreignId('item_id');
            $table->string('note')->nullable();
            $table->timestamps();
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        $root = GuardWorkspace::query()->create(['name' => 'root', 'launch' => 'ready']);
        GuardWorkspace::query()->create(['parent_id' => $root->id, 'name' => 'child']);
        $item = GuardItem::query()->create(['workspace_id' => $root->id, 'name' => 'picture', 'board' => 'main', 'role' => 'manager']);
        $root->update(['main_item_id' => $item->id]);
        $root->taggedItems()->attach($item->id, ['note' => 'synthetic']);
        GuardWorkspace::resolveRelationUsing('dynamicItems', fn (GuardWorkspace $workspace) => $workspace->hasMany(GuardItem::class, 'workspace_id'));
        $root->notifications()->create(['id' => '00000000-0000-0000-0000-000000000001', 'type' => 'synthetic', 'data' => []]);
        GuardWorkspace::$invocations = 0;

        Route::get('api/guard-workspaces', [GuardWorkspaceController::class, 'index']);
        Route::get('api/guard-workspaces/{id}', [GuardWorkspaceController::class, 'show']);
    }
}
