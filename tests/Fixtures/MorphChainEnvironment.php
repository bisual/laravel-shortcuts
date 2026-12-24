<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Tests\Fixtures;

use Bisual\LaravelShortcuts\CrudController;
use Bisual\LaravelShortcuts\CrudRepository;
use Bisual\LaravelShortcuts\Mcp\CrudMcpResource;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Note → subject (GuardFolder | GuardDocument) → container (GuardCabinet | GuardDrawer).
 * GuardFolder declares relations whose names a GuardDocument would forward to something executable.
 */
final class GuardNote extends Model
{
    protected $table = 'guard_notes';

    protected $guarded = [];

    public function subject()
    {
        return $this->morphTo();
    }
}

final class GuardFolder extends Model
{
    protected $table = 'guard_folders';

    protected $guarded = [];

    public function subject(): string
    {
        GuardDocument::$executions++;

        return 'subject';
    }

    public function container()
    {
        return $this->morphTo();
    }

    public function target()
    {
        return $this->morphTo('container');
    }

    public function owner()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function latest()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function recent()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function whereArchived()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function throughRestart()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function guardGlobalMacro()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function guardQueryMacro()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function onlyTrashed()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }

    public function archive()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }
}

final class GuardDocumentBuilder extends Builder
{
    public function archive(): void
    {
        GuardDocument::$executions++;
    }
}

final class GuardDocument extends Model
{
    use SoftDeletes;

    public static int $executions = 0;

    protected $table = 'guard_documents';

    protected $guarded = [];

    public function newEloquentBuilder($query)
    {
        return new GuardDocumentBuilder($query);
    }

    public function scopeRecent(Builder $query): void
    {
        self::$executions++;
    }

    public function subject(): string
    {
        self::$executions++;

        return 'subject';
    }

    public function restart()
    {
        self::$executions++;

        return $this->owner();
    }

    public function owner()
    {
        return $this->belongsTo(GuardDocumentOwner::class, 'owner_id');
    }

    public function target()
    {
        return $this->belongsTo(GuardDocumentOwner::class, 'owner_id');
    }
}

final class GuardFolderOwner extends Model
{
    protected $table = 'guard_owners';

    public function latest()
    {
        return $this->belongsTo(self::class, 'mentor_id');
    }
}

final class GuardDocumentOwner extends Model
{
    protected $table = 'guard_owners';
}

final class GuardCabinet extends Model
{
    protected $table = 'guard_cabinets';

    protected $guarded = [];

    public function owner()
    {
        return $this->belongsTo(GuardFolderOwner::class, 'owner_id');
    }
}

final class GuardDrawer extends Model
{
    protected $table = 'guard_drawers';

    protected $guarded = [];
}

final class GuardNotebook extends Model
{
    protected $table = 'guard_notebooks';

    protected $guarded = [];

    public function notes()
    {
        return $this->hasMany(GuardNote::class, 'notebook_id');
    }
}

/** @extends CrudRepository<GuardNotebook> */
final class GuardNotebookRepository extends CrudRepository
{
    public static $model = GuardNotebook::class;
}

/** @extends CrudRepository<GuardFolderOwner> */
final class GuardFolderOwnerRepository extends CrudRepository
{
    public static $model = GuardFolderOwner::class;
}

/** @extends CrudRepository<GuardNote> */
final class GuardNoteRepository extends CrudRepository
{
    public static $model = GuardNote::class;
}

/** @extends CrudController<GuardNote, GuardNoteRepository> */
final class GuardNoteController extends CrudController
{
    public static $repository = GuardNoteRepository::class;

    public static $model = GuardNote::class;

    public static array $authorize = ['index' => false, 'show' => false, 'store' => false, 'update' => false, 'destroy' => false];
}

/** @extends CrudMcpResource<GuardNote, GuardNoteRepository> */
final class GuardNoteMcpResource extends CrudMcpResource
{
    public static string $model = GuardNote::class;

    public static string $repository = GuardNoteRepository::class;

    public static array $authorize = ['index' => false, 'show' => false];

    public static function shouldRegister(?Authenticatable $user): bool
    {
        return true;
    }
}

/** @extends CrudMcpResource<GuardNotebook, GuardNotebookRepository> */
final class GuardNotebookMcpResource extends CrudMcpResource
{
    public static string $model = GuardNotebook::class;

    public static string $repository = GuardNotebookRepository::class;

    public static array $authorize = ['index' => false, 'show' => false];

    public static function shouldRegister(?Authenticatable $user): bool
    {
        return true;
    }
}

final class MorphChainEnvironment
{
    public static function setUp(): void
    {
        Builder::macro('guardGlobalMacro', function () {
            GuardDocument::$executions++;

            return $this;
        });
        QueryBuilder::macro('guardQueryMacro', function () {
            GuardDocument::$executions++;

            return $this;
        });

        Schema::create('guard_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notebook_id');
            $table->morphs('subject');
            $table->timestamps();
        });
        Schema::create('guard_folders', function (Blueprint $table): void {
            $table->id();
            $table->morphs('container');
            $table->foreignId('owner_id');
            $table->timestamps();
        });
        Schema::create('guard_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('guard_owners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mentor_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
        Schema::create('guard_cabinets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('owner_id');
            $table->timestamps();
        });
        Schema::create('guard_drawers', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });

        Schema::create('guard_notebooks', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });

        $notebook = GuardNotebook::query()->create();
        $owner = GuardFolderOwner::query()->forceCreate(['name' => 'owner']);
        $mentor = GuardFolderOwner::query()->forceCreate(['name' => 'mentor']);
        $owner->forceFill(['mentor_id' => $mentor->id])->save();
        $cabinet = GuardCabinet::query()->create(['owner_id' => $owner->id]);
        $drawer = GuardDrawer::query()->create();
        $subjects = [
            GuardFolder::query()->create(['container_type' => GuardCabinet::class, 'container_id' => $cabinet->id, 'owner_id' => $owner->id]),
            GuardFolder::query()->create(['container_type' => GuardDrawer::class, 'container_id' => $drawer->id, 'owner_id' => $owner->id]),
            GuardDocument::query()->create(['owner_id' => $owner->id]),
        ];

        foreach ($subjects as $subject) {
            GuardNote::query()->create(['notebook_id' => $notebook->id, 'subject_type' => $subject::class, 'subject_id' => $subject->id]);
        }

        GuardDocument::$executions = 0;

        Route::get('api/guard-notes', [GuardNoteController::class, 'index']);
        Route::get('api/guard-notes/{id}', [GuardNoteController::class, 'show']);
    }
}
