<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Tests\Fixtures;

use Bisual\LaravelShortcuts\CrudController;
use Bisual\LaravelShortcuts\CrudRepository;
use Bisual\LaravelShortcuts\Mcp\CrudMcpResource;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Root model: company → projects → servers → secrets (morph), with hidden columns,
 * hidden relations and hidden accessors at every level.
 */
final class GuardCompany extends Model
{
    protected $table = 'guard_companies';

    protected $guarded = [];

    protected $hidden = ['api_token', 'secrets', 'secret_preview'];

    /** @var list<string> */
    public array $searchable = ['name'];

    public function scopeNamedAcme(Builder $query): void
    {
        $query->where('name', 'Acme');
    }

    public function scopeNamed(Builder $query, string $name, ?string $alternative = null): void
    {
        $query->where('name', $name);

        if ($alternative !== null) {
            $query->orWhere('name', $alternative);
        }
    }

    #[Scope]
    protected function startingWith(Builder $query, string $prefix): void
    {
        $query->where('name', 'like', $prefix.'%');
    }

    public function projects(): HasMany
    {
        return $this->hasMany(GuardProject::class, 'company_id');
    }

    public function secrets(): MorphMany
    {
        return $this->morphMany(GuardSecret::class, 'secretable');
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(fn (): string => 'Company '.$this->name);
    }

    protected function secretPreview(): Attribute
    {
        return Attribute::get(fn (): string => (string) $this->api_token);
    }
}

final class GuardProject extends Model
{
    protected $table = 'guard_projects';

    protected $guarded = [];

    protected $hidden = ['internal_notes'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(GuardCompany::class, 'company_id');
    }

    public function servers(): HasMany
    {
        return $this->hasMany(GuardServer::class, 'project_id');
    }
}

final class GuardServer extends Model
{
    public static int $restarts = 0;

    public function restart()
    {
        self::$restarts++;

        return true;
    }

    protected $table = 'guard_servers';

    protected $guarded = [];

    protected $hidden = ['root_password', 'secrets'];

    public function project(): BelongsTo
    {
        return $this->belongsTo(GuardProject::class, 'project_id');
    }

    public function secrets(): MorphMany
    {
        return $this->morphMany(GuardSecret::class, 'secretable');
    }

    public function getRootPasswordHintAttribute(): string
    {
        return substr((string) $this->root_password, 0, 2);
    }
}

final class GuardSecret extends Model
{
    protected $table = 'guard_secrets';

    protected $guarded = [];

    protected $hidden = ['password'];

    public function secretable(): MorphTo
    {
        return $this->morphTo();
    }

    protected function maskedName(): Attribute
    {
        return Attribute::get(fn (): string => '*** '.$this->name);
    }
}

/** Uses `$visible` instead of `$hidden`. */
final class GuardWhitelisted extends Model
{
    protected $table = 'guard_companies';

    protected $guarded = [];

    protected $visible = ['id', 'name'];
}

/** Declares a hidden field as searchable: programming error. */
final class GuardBadSearchable extends Model
{
    protected $table = 'guard_companies';

    /** @var list<string> */
    public array $searchable = ['name', 'api_token'];

    protected $hidden = ['api_token'];
}

/** @extends CrudRepository<GuardCompany> */
final class GuardCompanyRepository extends CrudRepository
{
    public static $model = GuardCompany::class;
}

/** @extends CrudController<GuardCompany, GuardCompanyRepository> */
final class GuardRestrictedCompanyController extends CrudController
{
    public static $repository = GuardCompanyRepository::class;

    public static $model = GuardCompany::class;

    public static array $authorize = ['index' => false, 'show' => false, 'store' => false, 'update' => false, 'destroy' => false];

    public function index(Request $request, ?callable $callback = null): AnonymousResourceCollection
    {
        return parent::index($request, function (array &$params): void {
            $params['scopes'] = implode(',', array_filter([$params['scopes'] ?? null, 'namedAcme']));
        });
    }
}

/** @extends CrudRepository<GuardSecret> */
final class GuardSecretRepository extends CrudRepository
{
    public static $model = GuardSecret::class;
}

/** @extends CrudRepository<GuardWhitelisted> */
final class GuardWhitelistedRepository extends CrudRepository
{
    public static $model = GuardWhitelisted::class;
}

/** @extends CrudRepository<GuardBadSearchable> */
final class GuardBadSearchableRepository extends CrudRepository
{
    public static $model = GuardBadSearchable::class;
}

/** @extends CrudController<GuardCompany, GuardCompanyRepository> */
final class GuardCompanyController extends CrudController
{
    public static $repository = GuardCompanyRepository::class;

    public static $model = GuardCompany::class;

    public static array $authorize = ['index' => false, 'show' => false, 'store' => false, 'update' => false, 'destroy' => false];
}

/** @extends CrudController<GuardSecret, GuardSecretRepository> */
final class GuardSecretController extends CrudController
{
    public static $repository = GuardSecretRepository::class;

    public static $model = GuardSecret::class;

    public static array $authorize = ['index' => false, 'show' => false, 'store' => false, 'update' => false, 'destroy' => false];
}

/** @extends CrudMcpResource<GuardCompany, GuardCompanyRepository> */
final class GuardCompanyMcpResource extends CrudMcpResource
{
    public static string $model = GuardCompany::class;

    public static string $repository = GuardCompanyRepository::class;

    public static ?array $only = ['index', 'show'];

    public static array $authorize = ['index' => false, 'show' => false];

    public static function shouldRegister(?Authenticatable $user): bool
    {
        return true;
    }
}

/** @extends CrudMcpResource<GuardSecret, GuardSecretRepository> */
final class GuardSecretMcpResource extends CrudMcpResource
{
    public static string $model = GuardSecret::class;

    public static string $repository = GuardSecretRepository::class;

    public static ?array $only = ['index', 'show'];

    public static array $authorize = ['index' => false, 'show' => false];

    public static function shouldRegister(?Authenticatable $user): bool
    {
        return true;
    }
}

final class HiddenGuardEnvironment
{
    public const LEAK = 'LEAK-7f1c2b';

    public static function setUp(): void
    {
        Schema::create('guard_companies', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('api_token')->nullable();
            $table->timestamps();
        });

        Schema::create('guard_projects', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id');
            $table->string('title');
            $table->string('internal_notes')->nullable();
            $table->timestamps();
        });

        Schema::create('guard_servers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id');
            $table->string('host');
            $table->string('root_password')->nullable();
            $table->timestamps();
        });

        Schema::create('guard_secrets', function (Blueprint $table): void {
            $table->id();
            $table->morphs('secretable');
            $table->string('name');
            $table->string('password')->nullable();
            $table->timestamps();
        });

        $company = GuardCompany::query()->create(['name' => 'Acme', 'api_token' => self::LEAK.'-company']);
        $project = GuardProject::query()->create(['company_id' => $company->id, 'title' => 'Platform', 'internal_notes' => self::LEAK.'-notes']);
        $server = GuardServer::query()->create(['project_id' => $project->id, 'host' => 'db.acme.test', 'root_password' => self::LEAK.'-root']);
        GuardSecret::query()->create(['secretable_type' => GuardServer::class, 'secretable_id' => $server->id, 'name' => 'ssh', 'password' => self::LEAK.'-ssh']);
        GuardSecret::query()->create(['secretable_type' => GuardCompany::class, 'secretable_id' => $company->id, 'name' => 'bank', 'password' => self::LEAK.'-bank']);

        Route::get('api/guard-companies', [GuardCompanyController::class, 'index']);
        Route::get('api/guard-companies/{id}', [GuardCompanyController::class, 'show']);
        Route::get('api/guard-restricted-companies', [GuardRestrictedCompanyController::class, 'index']);
        Route::get('api/guard-secrets', [GuardSecretController::class, 'index']);
        Route::get('api/guard-secrets/{id}', [GuardSecretController::class, 'show']);
    }
}
