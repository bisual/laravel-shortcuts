<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\CrudController;
use Bisual\LaravelShortcuts\CrudRepository;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

final class ShowTestProduct extends Model
{
    protected $table = 'products';

    public function company(): BelongsTo
    {
        return $this->belongsTo(ShowTestCompany::class, 'company_id');
    }

    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    public function getCompanyLabelAttribute(): string
    {
        return 'Company '.$this->company_id;
    }
}

final class ShowTestCompany extends Model
{
    protected $table = 'companies';

    protected $primaryKey = 'company_key';

    protected $hidden = ['internal_code'];

    public function products(): HasMany
    {
        return $this->hasMany(ShowTestProduct::class, 'company_id');
    }
}

/** @extends CrudRepository<ShowTestProduct> */
final class ShowTestProductRepository extends CrudRepository
{
    public static $model = ShowTestProduct::class;

    public static function show(int|string|array|object $id, array $params = [], ?callable $callback = null, bool $withoutGlobalScopes = false): Model
    {
        if ($id === 'featured') {
            return parent::show(1, $params, fn (Builder $query) => $query->from('products as p'), $withoutGlobalScopes);
        }

        return parent::show($id, $params, $callback, $withoutGlobalScopes);
    }
}

/** @extends CrudController<ShowTestProduct, ShowTestProductRepository> */
final class ShowTestProductController extends CrudController
{
    public static $repository = ShowTestProductRepository::class;
}

beforeEach(function (): void {
    Schema::create('companies', function (Blueprint $table): void {
        $table->unsignedBigInteger('company_key')->primary();
        $table->string('name');
        $table->string('internal_code');
    });
    DB::table('companies')->insert(['company_key' => 23, 'name' => 'Example', 'internal_code' => 'private']);

    Schema::create('products', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('company_id');
        $table->nullableMorphs('owner');
        $table->string('title');
        $table->string('logo_url');
    });

    DB::table('products')->insert([
        ['id' => 1, 'company_id' => 23, 'title' => 'Own product', 'logo_url' => '/own.png'],
        ['id' => 2, 'company_id' => 24, 'title' => 'Other product', 'logo_url' => '/other.png'],
    ]);
    DB::table('products')->where('id', 1)->update(['owner_type' => ShowTestCompany::class, 'owner_id' => 23]);

    Gate::define('view', fn (GenericUser $user, ShowTestProduct $product): bool => $user->company_id === $product->company_id);
    Route::get('/products/{id}', [ShowTestProductController::class, 'show']);
    $this->actingAs(new GenericUser(['id' => 1, 'company_id' => 23]));
});

it('authorizes the complete model and returns the selected fields', function (): void {
    DB::enableQueryLog();

    $this->getJson('/products/1?select=title%7Clogo_url')
        ->assertOk()
        ->assertExactJson(['id' => 1, 'title' => 'Own product', 'logo_url' => '/own.png']);

    expect(DB::getQueryLog())->toHaveCount(1);
});

it('denies access to another company even with a narrow select', function (): void {
    $this->getJson('/products/2?select=title%7Clogo_url')->assertForbidden();
});

it('preserves a custom repository lookup using a table alias in one read', function (): void {
    DB::enableQueryLog();
    $this->getJson('/products/featured?select=title')
        ->assertOk()
        ->assertExactJson(['id' => 1, 'title' => 'Own product']);

    expect(DB::getQueryLog())->toHaveCount(1);
});

it('filters columns added by a global scope using the requested fields', function (string $field, array $response): void {
    $applications = 0;
    ShowTestProduct::addGlobalScope('variant', function (Builder $query) use (&$applications): void {
        $applications++;
        $query->addSelect(['variant' => DB::query()->selectRaw("'standard'")]);
    });

    DB::enableQueryLog();
    $this->getJson('/products/1?select='.$field)
        ->assertOk()
        ->assertExactJson($response);

    expect(DB::getQueryLog())->toHaveCount(1)->and($applications)->toBe(1);
})->with([
    'requested scoped column' => ['variant', ['id' => 1, 'variant' => 'standard']],
    'omitted scoped column' => ['title', ['id' => 1, 'title' => 'Own product']],
]);

it('hydrates once and keeps unselected attributes available to appended accessors', function (): void {
    $retrieved_companies = [];
    ShowTestProduct::retrieved(function (ShowTestProduct $product) use (&$retrieved_companies): void {
        $retrieved_companies[] = $product->company_id;
    });

    DB::enableQueryLog();
    $this->getJson('/products/1?select=title&append=company_label')
        ->assertOk()
        ->assertExactJson(['id' => 1, 'title' => 'Own product', 'company_label' => 'Company 23']);

    expect($retrieved_companies)->toBe([23])
        ->and(DB::getQueryLog())->toHaveCount(1);
});

it('filters loaded relations at each depth with their keys and model visibility', function (): void {
    DB::enableQueryLog();
    $this->getJson('/products/1?with=company..products&select=title,company.name,company..products.logo_url')
        ->assertOk()
        ->assertExactJson([
            'id' => 1, 'title' => 'Own product', 'company_id' => 23,
            'company' => [
                'company_key' => 23, 'name' => 'Example',
                'products' => [['id' => 1, 'company_id' => 23, 'logo_url' => '/own.png']],
            ],
        ]);

    expect(DB::getQueryLog())->toHaveCount(3);
});

it('rejects a hidden field in select before loading the model', function (): void {
    DB::enableQueryLog();
    $this->getJson('/products/1?with=company&select=title,company.name%7Cinternal_code')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('select');

    expect(DB::getQueryLog())->toBeEmpty();
});

it('keeps the complete eager-loaded model available to the policy and isolates its lazy loads', function (): void {
    Gate::define('view', function (GenericUser $user, ShowTestProduct $product): bool {
        return $product->company->internal_code === 'private'
            && $product->company->products->contains($product);
    });

    $this->getJson('/products/1?with=company&select=title,company.name')
        ->assertOk()
        ->assertExactJson([
            'id' => 1, 'title' => 'Own product', 'company_id' => 23,
            'company' => ['company_key' => 23, 'name' => 'Example'],
        ]);
});

it('filters a loaded morph relation with its own key', function (): void {
    DB::enableQueryLog();
    $this->getJson('/products/1?with=owner&select=title,owner.name')
        ->assertOk()
        ->assertExactJson([
            'id' => 1, 'title' => 'Own product', 'owner_id' => 23, 'owner_type' => ShowTestCompany::class,
            'owner' => ['company_key' => 23, 'name' => 'Example'],
        ]);
    expect(DB::getQueryLog())->toHaveCount(4);
});

it('validates the requested fields after authorizing the model', function (): void {
    $this->getJson('/products/1?select=missing')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('select');

    $this->getJson('/products/2?select=missing')->assertForbidden();
});

it('returns the complete response without a select', function (): void {
    $this->getJson('/products/1')
        ->assertOk()
        ->assertJsonPath('company_id', 23);
});
