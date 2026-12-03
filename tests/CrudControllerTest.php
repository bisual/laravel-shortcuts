<?php

declare(strict_types=1);

use Bisual\LaravelShortcuts\CrudController;
use Bisual\LaravelShortcuts\CrudRepository;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

final class ShowTestProduct extends Model
{
    protected $table = 'products';
}

/** @extends CrudRepository<ShowTestProduct> */
final class ShowTestProductRepository extends CrudRepository
{
    public static $model = ShowTestProduct::class;
}

/** @extends CrudController<ShowTestProduct, ShowTestProductRepository> */
final class ShowTestProductController extends CrudController
{
    public static $repository = ShowTestProductRepository::class;
}

beforeEach(function (): void {
    Schema::create('products', function (Blueprint $table): void {
        $table->id();
        $table->unsignedBigInteger('company_id');
        $table->string('title');
        $table->string('logo_url');
    });

    DB::table('products')->insert([
        ['id' => 1, 'company_id' => 23, 'title' => 'Own product', 'logo_url' => '/own.png'],
        ['id' => 2, 'company_id' => 24, 'title' => 'Other product', 'logo_url' => '/other.png'],
    ]);

    Gate::define('view', fn (GenericUser $user, ShowTestProduct $product): bool => $user->company_id === $product->company_id);
    Route::get('/products/{id}', [ShowTestProductController::class, 'show']);
    $this->actingAs(new GenericUser(['id' => 1, 'company_id' => 23]));
});

it('authorizes the complete model and returns the selected fields', function (): void {
    $this->getJson('/products/1?select=title%7Clogo_url')
        ->assertOk()
        ->assertExactJson(['id' => 1, 'title' => 'Own product', 'logo_url' => '/own.png']);
});

it('denies access to another company even with a narrow select', function (): void {
    $this->getJson('/products/2?select=title%7Clogo_url')->assertForbidden();
});

it('returns the complete response without a select', function (): void {
    $this->getJson('/products/1')
        ->assertOk()
        ->assertJsonPath('company_id', 23);
});
