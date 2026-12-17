<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts;

use BackedEnum;
use Bisual\LaravelShortcuts\Security\HiddenAttributeGuard;
use Carbon\Carbon;
use Closure;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Stringable;
use Illuminate\Validation\ValidationException;
use WeakMap;

/**
 * @template TModel of Model
 */
abstract class CrudRepository
{
    public const ACTION_INDEX = 'index';

    public const ACTION_SHOW = 'show';

    public const ACTION_STORE = 'store';

    public const ACTION_UPDATE = 'update';

    public const ACTION_DESTROY = 'destroy';

    /** @var class-string<TModel> */
    public static $model = Model::class;

    /**
     * Reserved query / tool parameters understood by {@see index()} / {@see show()}.
     *
     * Used by HTTP validation and MCP tool schemas.
     *
     * @return array<string, array{
     *     actions: list<string>,
     *     type: 'string'|'integer',
     *     validation: string,
     *     description: string,
     *     required: bool
     * }>
     */
    public static function parameterDefinitions(): array
    {
        return [
            'search' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Search term applied to the model $searchable fields (case-insensitive LIKE).',
                'required' => false,
            ],
            'with' => [
                'actions' => [self::ACTION_INDEX, self::ACTION_SHOW],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Eager-load relations, comma-separated. Use ".." for nested depth (e.g. company,members..user).',
                'required' => false,
            ],
            'without' => [
                'actions' => [self::ACTION_INDEX, self::ACTION_SHOW],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Skip default eager loads, comma-separated relation names.',
                'required' => false,
            ],
            'append' => [
                'actions' => [self::ACTION_INDEX, self::ACTION_SHOW],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Model appends (accessors), comma-separated.',
                'required' => false,
            ],
            'order_by' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Order clause, e.g. created_at:desc or relation..field:asc. Multiple orders comma-separated.',
                'required' => false,
            ],
            'order_by_direction' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Legacy sort direction. Prefer embedding :asc|:desc in order_by instead.',
                'required' => false,
            ],
            'page' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'integer',
                'validation' => 'integer|nullable',
                'description' => 'Page number when paginating. Presence of page or per_page enables pagination.',
                'required' => false,
            ],
            'per_page' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'integer',
                'validation' => 'integer|nullable',
                'description' => 'Page size when paginating (default 15).',
                'required' => false,
            ],
            'limit' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'integer',
                'validation' => 'integer|nullable',
                'description' => 'Max rows when not paginating.',
                'required' => false,
            ],
            'scopes' => [
                'actions' => [self::ACTION_INDEX],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Local Eloquent scopes as CSV, optional args after colon (e.g. active,forUser:12).',
                'required' => false,
            ],
            'select' => [
                'actions' => [self::ACTION_INDEX, self::ACTION_SHOW],
                'type' => 'string',
                'validation' => 'string|nullable',
                'description' => 'Columns to select. Nested relation fields with ".." and "|" for multiple fields.',
                'required' => false,
            ],
            'id' => [
                'actions' => [self::ACTION_SHOW, self::ACTION_UPDATE, self::ACTION_DESTROY],
                'type' => 'string',
                'validation' => 'required',
                'description' => 'Primary key (numeric id or UUID when the model uses HasUuids).',
                'required' => true,
            ],
        ];
    }

    /**
     * @return array<string, array{
     *     actions: list<string>,
     *     type: 'string'|'integer',
     *     validation: string,
     *     description: string,
     *     required: bool
     * }>
     */
    public static function parameterDefinitionsForAction(string $action): array
    {
        return array_filter(
            static::parameterDefinitions(),
            static fn (array $definition): bool => in_array($action, $definition['actions'], true),
        );
    }

    /**
     * Validation rules for index query params (HTTP Controllers + MCP index tools).
     *
     * @param  array<string, string|array<int, string>>  $extra
     * @return array<string, string|array<int, string>>
     */
    public static function indexValidationRules(array $extra = []): array
    {
        $rules = [];

        foreach (static::parameterDefinitionsForAction(self::ACTION_INDEX) as $name => $definition) {
            $rules[$name] = $definition['validation'];
        }

        return array_merge($rules, $extra);
    }

    /**
     * @param  array<string, string|array<int, string>>  $extra
     * @return array<string, string|array<int, string>>
     */
    public static function showValidationRules(array $extra = []): array
    {
        $rules = [];

        foreach (static::parameterDefinitionsForAction(self::ACTION_SHOW) as $name => $definition) {
            $rules[$name] = $definition['validation'];
        }

        return array_merge($rules, $extra);
    }

    /**
     * @param  array<string, int|string|bool|BackedEnum|null>  $params
     * @return LengthAwarePaginator<int, TModel>|Collection<int, TModel>
     */
    public static function index(array $params = [], bool $paginate = false, ?callable $callback = null): LengthAwarePaginator|Collection
    {
        HiddenAttributeGuard::assertQueryable(static::$model, $params);

        $perPage = $params['per_page'] ?? 15; // Obtener el número de elementos por página, predeterminado a 15
        unset($params['per_page']);
        $page = $params['page'] ?? 1; // Obtener el número de página, predeterminado a 1
        unset($params['page'], $params['total']);

        $limit = null;
        if (isset($params['limit'])) {
            $limit = $params['limit'];
            unset($params['limit']);
        }

        if (count($params) > 0) {
            // handling with, order_by and select
            $clause = self::getClause($params);

            $model_for_search = new static::$model;
            /** @var list<string>|null $searchable_fields */
            $searchable_fields = get_object_vars($model_for_search)['searchable'] ?? null;

            $search = null;
            if (isset($params['search']) && $searchable_fields !== null && count($searchable_fields) > 0) {
                $search = $params['search'];
                unset($params['search']);
            }

            // Scopes
            $scopes = null;
            if (array_key_exists('scopes', $params)) {
                $scopes = $params['scopes'];
                unset($params['scopes']);
            }

            // Without
            $without = null;
            if (array_key_exists('without', $params)) {
                $without = $params['without'];
                unset($params['without']);
            }

            // Append
            $append = null;
            if (array_key_exists('append', $params)) {
                $append = $params['append'];
                unset($params['append']);
            }

            // Extra parameters treatment
            if (is_callable($callback)) {
                $callback($clause, $params);
            }

            /** @var list<array<int, int|string|bool|null>> $whereClause */
            $whereClause = [];

            if (count($params) > 0) {
                $model_inst = (new static::$model);

                foreach ($params as $attr => $val) {
                    if ($val !== null && $val !== '') {
                        $relation_filter = self::getRelationFilter($model_inst, $attr);

                        if ($relation_filter !== null) {
                            self::applyRelationExistenceFilter($clause, $model_inst, $relation_filter['relation'], $relation_filter['attribute'], $val);
                        } elseif ($val === 'null') {
                            $whereClause[] = [$attr, null]; // $q->whereNull($attribute);
                        } elseif ($val === 'notnull') {
                            $clause->whereNotNull($attr);
                        } elseif ($val instanceof BackedEnum) {
                            $clause->where($attr, $val);
                        } elseif (is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}\.\.\d{4}-\d{2}-\d{2}$/', $val) === 1) {
                            [$range_from, $range_to] = explode('..', $val, 2);
                            $clause->whereDate($attr, '>=', $range_from)
                                ->whereDate($attr, '<=', $range_to);
                        } elseif (str_contains((string) $val, ',')) {
                            $clause->whereIn($attr, explode(',', $val));
                        } elseif (is_numeric($val) || is_bool($val) || $val === 'false' || $val === 'true') {
                            $whereClause[] = [$attr, $val];
                        } elseif (
                            $model_inst->hasCast($attr, ['date', 'datetime', 'immutable_date', 'immutable_datetime'])
                            || in_array($attr, ['created_at', 'updated_at', 'deleted_at'], true)
                        ) {
                            $clause->whereDate($attr, Carbon::parse($val));
                        } else {
                            // whereLike is case-insensitive on PostgreSQL (plain LIKE is not).
                            $clause->whereLike($attr, "%{$val}%");
                        }
                    }
                }
            }

            $clause = $clause->where($whereClause);

            // Process Scopes
            if (is_string($scopes)) {
                foreach (explode(',', $scopes) as $scope) {
                    $scope_destruct = explode(':', $scope);
                    if (count($scope_destruct) > 0) {
                        $scope_method = array_shift($scope_destruct);
                        $clause->{$scope_method}(...$scope_destruct);
                    }
                }
            }

            // Process Without
            if ($without) {
                foreach (explode(',', $without) as $w) {
                    $clause->without($w);
                }
            }

            // Process Searchable Fields (case-insensitive via whereLike)
            if ($search) {
                $clause->where(function (Builder $query) use (&$searchable_fields, &$search): void {
                    $needle = "%{$search}%";
                    foreach ($searchable_fields as $idx => $search_field) {
                        $parts = explode('.', $search_field);
                        if (count($parts) === 2) {
                            if ($idx === 0) {
                                $query->whereHas($parts[0], function (Builder $query) use (&$parts, $needle): void {
                                    $query->whereLike($parts[1], $needle);
                                });
                            } else {
                                $query->orWhereHas($parts[0], function (Builder $query) use (&$parts, $needle): void {
                                    $query->whereLike($parts[1], $needle);
                                });
                            }
                        } elseif ($idx === 0) {
                            $query->whereLike($search_field, $needle);
                        } else {
                            $query->orWhereLike($search_field, $needle);
                        }
                    }
                });
            }

            self::applyDefaultIndexOrderIfMissing($clause);

            if ($paginate) {
                $data = $clause->paginate($perPage, ['*'], 'page', $page);
            } else {
                if ($limit) {
                    $clause->limit($limit);
                }
                $data = $clause->get();
            }

            if ($append !== null) {
                foreach ($data as $record) {
                    foreach (str($append)->explode(',') as $append_item) {
                        self::appendAttribute($record, str($append_item)->trim());
                    }
                }
            }

            /** @var LengthAwarePaginator<int, TModel>|Collection<int, TModel> $data */
            return $data;
        }

        if (is_callable($callback)) {
            $clause = self::newQuery();
            $callback($clause, $params);
            self::applyDefaultIndexOrderIfMissing($clause);

            /** @var LengthAwarePaginator<int, TModel>|Collection<int, TModel> */
            return $paginate ? $clause->paginate($perPage, ['*'], 'page', $page) : $clause->get();
        }

        $clause = self::newQuery();
        self::applyDefaultIndexOrderIfMissing($clause);

        /** @var LengthAwarePaginator<int, TModel>|Collection<int, TModel> */
        return $paginate
            ? $clause->paginate($perPage, ['*'], 'page', $page)
            : $clause->get();
    }

    /**
     * @param  int|string|array<string, int|string>|object  $id
     * @param  array<string, int|string|bool|BackedEnum|null>  $params
     * @return TModel
     */
    public static function show(int|string|array|object $id, array $params = [], ?callable $callback = null, bool $withoutGlobalScopes = false): Model
    {
        HiddenAttributeGuard::assertQueryable(static::$model, $params);

        // handling with, order_by and select
        $clause = self::getClause($params, $withoutGlobalScopes);

        if ($callback !== null) {
            $callback($clause, $params);
        }

        if ($id instanceof static::$model) {
            return $id;
        } // ja li hem passat el model

        if (is_object($id)) {
            $id = $id->id;
        } // per si li hem passat algun altre objecte
        elseif (is_array($id)) {
            $id = $id['id'];
        } // per si li hem passat en array

        $shouldLookupByUuid = ! is_numeric($id) && in_array(HasUuids::class, class_uses_recursive(static::$model), strict: true);

        if ($shouldLookupByUuid) {
            $uuid_model = App::make(static::$model);
            $uuid_field = $uuid_model->uniqueIds()[0] ?? 'uuid';
            $clause->where($uuid_field, $id);
        } else {
            $clause->where(App::make(static::$model)->getKeyName(), $id);
        }

        $model = $clause->sole();

        if (isset($params['append']) && $params['append'] !== '') {
            foreach (explode(',', $params['append']) as $append) {
                $model->append($append);
            }
        }

        return $model;
    }

    /**
     * Show for HTTP/MCP responses: authorize on the complete model (one query),
     * then restrict JSON fields with select in memory — no second lookup.
     *
     * @param  array<string, int|string|bool|BackedEnum|null>  $params
     * @param  (callable(TModel): void)|null  $authorize
     * @return TModel
     */
    public static function showForResponse(
        int|string|array|object $id,
        array $params = [],
        ?callable $authorize = null,
        ?callable $callback = null,
        bool $withoutGlobalScopes = false,
    ): Model {
        if ($authorize === null) {
            return static::show($id, $params, $callback, $withoutGlobalScopes);
        }

        $select = Arr::pull($params, 'select');
        $has_select = is_string($select) && $select !== '';

        if ($has_select) {
            HiddenAttributeGuard::assertQueryable(static::$model, ['select' => $select]);
        }

        $model = static::show($id, $params, $callback, $withoutGlobalScopes);

        $authorize($has_select ? self::cloneForAuthorization($model, new WeakMap) : $model);

        return $has_select
            ? self::applyResponseSelect($model, $select, isset($params['with']) && is_string($params['with']) ? $params['with'] : null)
            : $model;
    }

    public static function applyResponseSelect(Model $model, mixed $select, ?string $with = null): Model
    {
        if (! is_string($select)) {
            throw ValidationException::withMessages(['select' => 'The select parameter must be a string.']);
        }

        return self::filterResponseFields($model, self::getParamsStructure($with, string_select: $select));
    }

    /** @param WeakMap<Model, Model> $copies */
    private static function cloneForAuthorization(Model $model, WeakMap $copies): Model
    {
        if (isset($copies[$model])) {
            return $copies[$model];
        }

        // Keep relations loaded by the policy out of a response restricted by select.
        $copy = $copies[$model] = clone $model;
        foreach ($model->getRelations() as $name => $related) {
            if ($related instanceof Model) {
                $copy->setRelation($name, self::cloneForAuthorization($related, $copies));
            } elseif ($related instanceof Collection) {
                $copy->setRelation($name, $related->map(
                    fn ($child) => $child instanceof Model ? self::cloneForAuthorization($child, $copies) : $child
                ));
            }
        }

        return $copy;
    }

    /** @param array{select?: list<string>, with?: array<string, array>} $fields */
    private static function filterResponseFields(Model $model, array $fields, ?Model $parent = null, ?string $relation = null): Model
    {
        $response_model = clone $model;
        $relations = array_intersect_key($fields['with'] ?? [], $model->getRelations());

        if (! empty($fields['select']) && ! in_array('*', $fields['select'], true)) {
            $attributes = array_keys($model->getAttributes());
            $unknown_fields = array_diff($fields['select'], $attributes);
            if ($unknown_fields !== []) {
                throw ValidationException::withMessages(['select' => 'Unknown fields: '.implode(', ', $unknown_fields).'.']);
            }

            $selected = array_merge(
                [$model->getKeyName()],
                $fields['select'],
                $parent !== null && $relation !== null ? self::getForeignKeyData($parent, $relation) : [],
                self::getParentForeignKeysForNestedRelations($model, array_keys($relations)),
            );
            $response_model->makeHidden(array_diff($attributes, $selected));
        }

        foreach ($relations as $name => $related_fields) {
            $related = $model->getRelation($name);
            if ($related instanceof Model) {
                $response_model->setRelation($name, self::filterResponseFields($related, $related_fields, $model, $name));
            } elseif ($related instanceof Collection) {
                $response_model->setRelation($name, $related->map(
                    fn ($child) => $child instanceof Model ? self::filterResponseFields($child, $related_fields, $model, $name) : $child
                ));
            }
        }

        return $response_model;
    }

    /**
     * @return TModel
     */
    public static function store(array $data): Model
    {
        return (static::$model)::query()->create($data);
    }

    /**
     * @param  int|string|array<string, int|string>|object  $model
     * @return TModel
     */
    public static function update(int|string|array|object $model, array $params): Model
    {
        $model = self::show($model);

        $model->update($params);

        return $model->refresh();
    }

    /**
     * @param  int|string|array<string, int|string>|object  $model
     * @return TModel
     */
    public static function destroy(int|string|array|object $model, ?callable $callback = null): Model
    {
        $model = self::show($model);

        if ($callback !== null) {
            $callback($model->getKey());
        }

        $model->delete();

        return $model;
    }

    /**
     * @param  array<string, int|string|bool|BackedEnum|null>  $params
     * @return Builder<TModel>
     */
    protected static function getClause(array &$params = [], bool $withoutGlobalScopes = false): Builder
    {
        $clause = self::newQuery($withoutGlobalScopes);

        // With
        $with = null;
        if (isset($params['with'])) {
            $with = $params['with'];
            unset($params['with']);
        }

        // Order by
        $order_by = null;
        if (isset($params['order_by'])) {
            $order_by = $params['order_by'];
            unset($params['order_by']);
        }

        // Select
        $select = null;
        if (isset($params['select'])) {
            $select = $params['select'];
            unset($params['select']);
        }

        if ($with || $order_by || $select) {
            $with_constraints = $with ? self::extractWithConstraints($params, $with) : [];

            self::handleWithOrderByAndSelect($clause, $with, $order_by, $select, $with_constraints);
        }

        return $clause;
    }

    /**
     * @return Builder<TModel>
     */
    protected static function newQuery(bool $withoutGlobalScopes = false): Builder
    {
        return $withoutGlobalScopes
            ? static::$model::query()->withoutGlobalScopes()
            : static::$model::query();
    }

    /**
     * @param  Builder<TModel>  $clause
     */
    private static function applyDefaultIndexOrderIfMissing(Builder $clause): void
    {
        $base_query = $clause->getQuery();
        $query_already_has_ordering = ! empty($base_query->orders) || ! empty($base_query->unionOrders);

        if ($query_already_has_ordering) {
            return;
        }

        $clause->orderBy($clause->getModel()->getQualifiedKeyName());
    }

    /**
     * @param  array<string, list<array{attribute: string, value: int|string|bool|BackedEnum|null}>>  $with_constraints
     */
    private static function handleWithOrderByAndSelect(Builder $clause, ?string $with = null, ?string $order_by = null, ?string $select = null, array $with_constraints = []): void
    {
        $struct = self::getParamsStructure($with, $order_by, $select, $with_constraints);
        self::processParamsStructure($clause, $struct);
        self::applyRelationExistenceFilters($clause, $struct);
    }

    /**
     * @param  array{
     *     with?: array<string, array{
     *         with?: array<string, array{
     *             with?: array<string, array{
     *                 select?: list<string>,
     *                 order_by?: array<string, string>,
     *                 constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *             }>,
     *             select?: list<string>,
     *             order_by?: array<string, string>,
     *             constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *         }>,
     *         select?: list<string>,
     *         order_by?: array<string, string>,
     *         constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *     }>,
     *     select?: list<string>,
     *     order_by?: array<string, string>,
     *     constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     * }  $struct
     */
    private static function processParamsStructure(Builder|Relation $clause, array $struct, ?Model $parent_model = null, ?string $relation = null): void
    {
        // SELECT
        if (! empty($struct['select'])) {
            /** @var list<string> $select_fields */
            $select_fields = self::buildSelectRequiredFields($struct['select'], $parent_model, $relation);

            // BelongsTo / MorphTo FKs live on THIS model; keep them when nested with is present.
            if (! empty($struct['with'])) {
                $select_fields = array_values(array_unique(array_merge(
                    $select_fields,
                    self::getParentForeignKeysForNestedRelations($clause->getModel(), array_keys($struct['with'])),
                )));
            }

            $clause->select($select_fields);
        }

        // ORDER BY
        if (! empty($struct['order_by'])) {
            $order_field = array_key_first($struct['order_by']);
            $direction = $struct['order_by'][$order_field];
            $clause->orderBy($order_field, $direction);
        }

        // CONSTRAINTS on eager-loaded relations (?with=relation&relation.attribute=value)
        if (! empty($struct['constraints'])) {
            foreach ($struct['constraints'] as $constraint) {
                self::applyEagerLoadConstraint($clause, $constraint['attribute'], $constraint['value']);
            }
        }

        // WITH
        if (! empty($struct['with'])) {
            foreach ($struct['with'] as $nested_relation => $config) {
                $parent_model_for_relation = $clause->getModel();
                $relation_instance = self::getRelation($parent_model_for_relation, $nested_relation);

                if ($relation_instance instanceof MorphTo) {
                    $clause->with($nested_relation, function (MorphTo $query) use ($nested_relation, $config, $clause): void {
                        $parent_model = $clause->getModel();
                        self::processMorphToWith($query, $config, $parent_model, $nested_relation);
                    });

                    continue;
                }

                $clause->with($nested_relation, function (Relation $r) use ($nested_relation, $config, $clause): void {
                    $parent_model = $clause->getModel();
                    self::processParamsStructure($r, $config, $parent_model, $nested_relation);
                });
            }
        }
    }

    /**
     * @param  array{
     *     with?: array<string, array{
     *         with?: array<string, array{
     *             with?: array<string, array{
     *                 select?: list<string>,
     *                 order_by?: array<string, string>,
     *                 constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *             }>,
     *             select?: list<string>,
     *             order_by?: array<string, string>,
     *             constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *         }>,
     *         select?: list<string>,
     *         order_by?: array<string, string>,
     *         constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *     }>,
     *     select?: list<string>,
     *     order_by?: array<string, string>,
     *     constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     * }  $config
     */
    private static function processMorphToWith(MorphTo $morph_to, array $config, Model $parent_model, string $relation): void
    {
        $nested_with = $config['with'] ?? [];
        $constraints = $config['constraints'] ?? [];
        unset($config['with'], $config['constraints']);

        self::processParamsStructure($morph_to, $config, $parent_model, $relation);
        self::constrainMorphTo($morph_to, $constraints);

        if ($nested_with === []) {
            return;
        }

        /** @var array<class-string<Model>, array<string, Closure(Relation): void>> $morph_with */
        $morph_with = [];

        foreach (array_keys($morph_to->getDictionary()) as $type) {
            $class = Model::getActualClassNameForMorph((string) $type);

            /** @var array<string, Closure(Relation): void> $with_for_type */
            $with_for_type = [];

            foreach ($nested_with as $nested_relation => $nested_config) {
                if (! method_exists($class, $nested_relation)) {
                    continue;
                }

                $with_for_type[$nested_relation] = function (Relation $r) use ($class, $nested_relation, $nested_config): void {
                    self::processParamsStructure($r, $nested_config, new $class, $nested_relation);
                };
            }

            if ($with_for_type !== []) {
                $morph_with[$class] = $with_for_type;
            }
        }

        if ($morph_with !== []) {
            $morph_to->morphWith($morph_with);
        }
    }

    /**
     * Create an array processing params.
     *
     * @param  array<string, list<array{attribute: string, value: int|string|bool|BackedEnum|null}>>  $with_constraints
     * @return array{
     *     with?: array<string, array{
     *         with?: array<string, array{
     *             with?: array<string, array{
     *                 select?: list<string>,
     *                 order_by?: array<string, string>,
     *                 constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *             }>,
     *             select?: list<string>,
     *             order_by?: array<string, string>,
     *             constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *         }>,
     *         select?: list<string>,
     *         order_by?: array<string, string>,
     *         constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *     }>,
     *     select?: list<string>,
     *     order_by?: array<string, string>,
     *     constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     * }
     */
    private static function getParamsStructure(?string $string_with = null, ?string $string_order_by = null, ?string $string_select = null, array $with_constraints = []): array
    {
        /** @var array{with?: array<string, array{with?: array<string, array{with?: array<string, array{select?: list<string>, order_by?: array<string, string>, constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>}>, select?: list<string>, order_by?: array<string, string>, constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>}>, select?: list<string>, order_by?: array<string, string>, constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>}>, select?: list<string>, order_by?: array<string, string>, constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>} $struct */
        $struct = [];

        if ($string_with) {
            // process $string_with --> skeleton of $struct
            foreach (explode(',', $string_with) as $with_segment) {
                $current = &$struct;
                foreach (explode('..', $with_segment) as $relation) {
                    if (! isset($current['with'][$relation])) {
                        $current['with'][$relation] = ['with' => []];
                    }

                    $current = &$current['with'][$relation];
                }
            }
        }

        if ($string_order_by) {
            // process $string_order_by
            foreach (explode(',', $string_order_by) as $order_by_segment) {
                // if it doesn't have '..', we are on the main table
                if (! str_contains($order_by_segment, '.')) {
                    $current = &$struct;
                    $parts = explode(':', $order_by_segment);
                    $order_by_direction = (count($parts) === 2) ? array_pop($parts) : 'asc';
                    $current['order_by'] = [
                        $parts[0] => $order_by_direction,
                    ];
                } else {
                    $current = &$struct['with'];
                    foreach (explode('..', $order_by_segment) as $relation_path) {
                        if (str_contains($relation_path, '.')) {
                            $parts = explode(':', $relation_path);
                            $order_by_direction = (count($parts) === 2) ? array_pop($parts) : 'asc';
                            [$key, $order_by] = explode('.', $parts[0], 2);
                            if (! array_key_exists($key, $current)) {
                                throw new Exception("You can't order by field that are not in the relation.");
                            }

                            $current[$key]['order_by'] = [
                                $order_by => $order_by_direction,
                            ];
                        } else {
                            if (! array_key_exists($relation_path, $current)) {
                                throw new Exception("You can't order by field that are not in the relation.");
                            }

                            $current = &$current[$relation_path]['with'];
                        }
                    }
                }
            }
        }

        if ($string_select) {
            // process $string_select
            foreach (explode(',', $string_select) as $select_segment) {
                // if it doesn't have '..', we are on the main table
                if (! str_contains($select_segment, '.')) {
                    $current = &$struct;
                    $current['select'] = explode('|', $select_segment);
                } else {
                    $current = &$struct['with'];
                    foreach (explode('..', $select_segment) as $relation_path) {
                        if (str_contains($relation_path, '.')) {
                            [$key, $select] = explode('.', $relation_path, 2);
                            if (! array_key_exists($key, $current)) {
                                throw new Exception("You can't select field that are not in the relation.");
                            }

                            $current[$key]['select'] = explode('|', $select);
                        } else {
                            if (! array_key_exists($relation_path, $current)) {
                                throw new Exception("You can't select field that are not in the relation.");
                            }

                            $current = &$current[$relation_path]['with'];
                        }
                    }
                }
            }
        }

        self::attachWithConstraints($struct, $with_constraints);

        return $struct;
    }

    /**
     * Pull `relation.attribute=value` params that target eager-loaded relations.
     *
     * @param  array<string, int|string|bool|BackedEnum|null>  $params
     * @return array<string, list<array{attribute: string, value: int|string|bool|BackedEnum|null}>>
     */
    private static function extractWithConstraints(array &$params, string $with): array
    {
        /** @var array<string, true> $relation_paths */
        $relation_paths = [];

        foreach (explode(',', $with) as $segment) {
            $segment = mb_trim($segment);
            if ($segment === '') {
                continue;
            }

            /** @var list<string> $current_path */
            $current_path = [];

            foreach (explode('..', $segment) as $relation) {
                $current_path[] = $relation;
                $relation_paths[implode('.', $current_path)] = true;
            }
        }

        /** @var array<string, list<array{attribute: string, value: int|string|bool|BackedEnum|null}>> $constraints */
        $constraints = [];

        foreach ($params as $attr => $val) {
            if (! str_contains($attr, '.') || str_ends_with($attr, '.')) {
                continue;
            }

            $last_dot = mb_strrpos($attr, '.');

            if ($last_dot === false) {
                continue;
            }

            $relation_path = mb_substr($attr, 0, $last_dot);
            $attribute = mb_substr($attr, $last_dot + 1);

            if (! isset($relation_paths[$relation_path])) {
                continue;
            }

            $constraints[$relation_path][] = [
                'attribute' => $attribute,
                'value' => $val,
            ];
            unset($params[$attr]);
        }

        return $constraints;
    }

    /**
     * @param  array{
     *     with?: array<string, array{
     *         with?: array<string, array{
     *             with?: array<string, array{
     *                 select?: list<string>,
     *                 order_by?: array<string, string>,
     *                 constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *             }>,
     *             select?: list<string>,
     *             order_by?: array<string, string>,
     *             constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *         }>,
     *         select?: list<string>,
     *         order_by?: array<string, string>,
     *         constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *     }>,
     *     select?: list<string>,
     *     order_by?: array<string, string>,
     *     constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     * }  $struct
     * @param  array<string, list<array{attribute: string, value: int|string|bool|BackedEnum|null}>>  $with_constraints
     */
    private static function attachWithConstraints(array &$struct, array $with_constraints): void
    {
        foreach ($with_constraints as $path => $filters) {
            $current = &$struct;
            foreach (explode('.', $path) as $relation) {
                if (! isset($current['with'][$relation])) {
                    unset($current);

                    continue 2;
                }

                $current = &$current['with'][$relation];
            }

            $current['constraints'] = array_merge($current['constraints'] ?? [], $filters);
            unset($current);
        }
    }

    private static function applyEagerLoadConstraint(Builder|Relation $clause, string $attribute, int|string|bool|BackedEnum|null $val): void
    {
        if ($val === null || $val === 'null') {
            $clause->whereNull($attribute);
        } elseif ($val === 'notnull') {
            $clause->whereNotNull($attribute);
        } elseif ($val instanceof BackedEnum) {
            $clause->where($attribute, $val);
        } elseif (is_string($val) && preg_match('/^\d{4}-\d{2}-\d{2}\.\.\d{4}-\d{2}-\d{2}$/', $val) === 1) {
            [$range_from, $range_to] = explode('..', $val, 2);
            $clause->whereDate($attribute, '>=', $range_from)
                ->whereDate($attribute, '<=', $range_to);
        } elseif (str_contains((string) $val, ',')) {
            $clause->whereIn($attribute, explode(',', $val));
        } elseif (is_numeric($val) || is_bool($val) || $val === 'false' || $val === 'true') {
            $clause->where($attribute, $val);
        } else {
            $clause->whereLike($attribute, "%{$val}%");
        }
    }

    private static function getRelation(Model $model, string $relation): ?Relation
    {
        if (! method_exists($model, $relation)) {
            return null;
        }

        $relation_instance = $model->{$relation}();

        return $relation_instance instanceof Relation ? $relation_instance : null;
    }

    /**
     * @return array{relation: string, attribute: string}|null
     */
    private static function getRelationFilter(Model $model, string $attr): ?array
    {
        $separator = str_contains($attr, '.') ? '.' : '-';

        $parts = explode($separator, $attr);

        if (count($parts) < 2) {
            return null;
        }

        $attribute = array_pop($parts);
        $relation = implode($separator, $parts);

        if (self::getRelation($model, explode('.', $relation)[0]) === null) {
            return null;
        }

        return [
            'relation' => $relation,
            'attribute' => $attribute,
        ];
    }

    /**
     * Filter parent rows by related attributes. MorphTo uses whereHasMorph so each type is queried on its own table.
     */
    private static function applyRelationExistenceFilter(Builder $clause, Model $model, string $relation, string $attribute, int|string|bool|BackedEnum|null $val): void
    {
        $top_relation = explode('.', $relation)[0];
        $relation_instance = self::getRelation($model, $top_relation);

        if ($relation_instance instanceof MorphTo) {
            $types = self::morphTypesHavingColumn($model, $relation_instance, $attribute);

            $clause->whereHasMorph($top_relation, $types, function (Builder $query) use ($attribute, $val): void {
                self::applyEagerLoadConstraint($query, $attribute, $val);
            });

            return;
        }

        if ($relation_instance === null) {
            return;
        }

        $table = $relation_instance->getRelated()->getTable();

        $clause->whereHas($relation, function (Builder $q) use ($attribute, $val, $table): void {
            self::applyEagerLoadConstraint($q, $table.'.'.$attribute, $val);
        });
    }

    /**
     * @param  array{
     *     with?: array<string, array{
     *         with?: array<string, array{
     *             with?: array<string, array{
     *                 select?: list<string>,
     *                 order_by?: array<string, string>,
     *                 constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *             }>,
     *             select?: list<string>,
     *             order_by?: array<string, string>,
     *             constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *         }>,
     *         select?: list<string>,
     *         order_by?: array<string, string>,
     *         constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     *     }>,
     *     select?: list<string>,
     *     order_by?: array<string, string>,
     *     constraints?: list<array{attribute: string, value: int|string|bool|BackedEnum|null}>
     * }  $struct
     */
    private static function applyRelationExistenceFilters(Builder $clause, array $struct): void
    {
        foreach ($struct['with'] ?? [] as $relation => $config) {
            if (empty($config['constraints'])) {
                continue;
            }

            $model = $clause->getModel();

            foreach ($config['constraints'] as $constraint) {
                self::applyRelationExistenceFilter($clause, $model, $relation, $constraint['attribute'], $constraint['value']);
            }
        }
    }

    /**
     * @param  list<array{attribute: string, value: int|string|bool|BackedEnum|null}>  $constraints
     */
    private static function constrainMorphTo(MorphTo $morph_to, array $constraints): void
    {
        if ($constraints === []) {
            return;
        }

        /** @var array<class-string<Model>, Closure(Builder): void> $callbacks */
        $callbacks = [];

        foreach (array_keys($morph_to->getDictionary()) as $type) {
            $class = Model::getActualClassNameForMorph((string) $type);

            $applicable = array_values(array_filter(
                $constraints,
                fn (array $constraint): bool => self::modelHasColumn($class, $constraint['attribute'])
            ));

            if ($applicable === []) {
                continue;
            }

            $callbacks[$class] = function (Builder $query) use ($applicable): void {
                foreach ($applicable as $constraint) {
                    self::applyEagerLoadConstraint($query, $constraint['attribute'], $constraint['value']);
                }
            };
        }

        if ($callbacks !== []) {
            $morph_to->constrain($callbacks);
        }
    }

    /**
     * @return list<class-string<Model>>
     */
    private static function morphTypesHavingColumn(Model $model, MorphTo $relation, string $attribute): array
    {
        /** @var Collection<int, string|BackedEnum> $morph_types */
        $morph_types = $model->newModelQuery()
            ->distinct()
            ->pluck($relation->getMorphType())
            ->filter();

        return $morph_types
            ->map(function (string|BackedEnum $type) use ($attribute): ?string {
                $type = $type instanceof BackedEnum ? (string) $type->value : $type;
                $class = Relation::getMorphedModel($type) ?? Model::getActualClassNameForMorph($type);

                return self::modelHasColumn($class, $attribute) ? $class : null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private static function modelHasColumn(string $class, string $column): bool
    {
        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return false;
        }

        /** @var Model $model */
        $model = new $class;

        return $model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), $column);
    }

    /**
     * Columns that must be selected on the related model for eager-loading `$model->$relation`.
     *
     * BelongsTo / MorphTo keep the FK on the parent — do not project it onto the related table.
     * HasOne / HasMany / Morph* keep the FK on the related table — include it here.
     *
     * @return list<string>
     */
    private static function getForeignKeyData(Model $model, string $relation): array
    {
        $relation_instance = self::getRelation($model, $relation);

        if ($relation_instance === null) {
            throw new Exception("Relation '{$relation}' not found in model ".$model::class);
        }

        // MorphTo extends BelongsTo: FK + morph type live on the parent model.
        if ($relation_instance instanceof MorphTo) {
            return [];
        }

        // BelongsTo: related model only needs its owner key (usually already `id`).
        if ($relation_instance instanceof BelongsTo) {
            return [$relation_instance->getOwnerKeyName()];
        }

        // BelongsToMany: matching uses the pivot; related model only needs its key.
        if ($relation_instance instanceof BelongsToMany) {
            return [];
        }

        if ($relation_instance instanceof MorphOne || $relation_instance instanceof MorphMany) {
            return [
                $relation_instance->getForeignKeyName(),
                $relation_instance->getMorphType(),
            ];
        }

        if (method_exists($relation_instance, 'getForeignKeyName')) {
            return [$relation_instance->getForeignKeyName()];
        }

        return [];
    }

    /**
     * FK / morph columns that must stay on `$model` so nested BelongsTo / MorphTo eager loads work
     * when `$model` itself uses a limited `select`.
     *
     * @param  list<string>  $nested_relations
     * @return list<string>
     */
    private static function getParentForeignKeysForNestedRelations(Model $model, array $nested_relations): array
    {
        /** @var list<string> $columns */
        $columns = [];

        foreach ($nested_relations as $nested_relation) {
            $relation_instance = self::getRelation($model, $nested_relation);

            if ($relation_instance === null) {
                throw new Exception("Relation '{$nested_relation}' not found in model ".$model::class);
            }

            if ($relation_instance instanceof MorphTo) {
                $columns[] = $relation_instance->getForeignKeyName();
                $columns[] = $relation_instance->getMorphType();

                continue;
            }

            if ($relation_instance instanceof BelongsTo) {
                $columns[] = $relation_instance->getForeignKeyName();
            }
        }

        return array_values(array_unique($columns));
    }

    /**
     * Build the select required fomat and fields.
     *
     * @param  list<string>  $select_fields
     * @return list<string>
     */
    private static function buildSelectRequiredFields(array $select_fields, ?Model $parent_model = null, ?string $relation = null): array
    {
        return array_values(array_unique(array_merge( // array_unique if we get the id from the front
            ['id'],
            $select_fields,
            $parent_model && $relation ? self::getForeignKeyData($parent_model, $relation) : []
        )));
    }

    private static function appendAttribute(Model $record, Stringable $append): void
    {
        $is_appending_main_model = $append->doesntContain('.');

        if ($is_appending_main_model) {
            $attributes = $append;

            $record->append($attributes->toString());

            return;
        }

        $relationship_names = $append->explode('.');

        $relationship_attributes = $relationship_names->pop();

        $current_record = $record;

        foreach ($relationship_names as $relationship_name) {
            if (! $current_record->relationLoaded($relationship_name)) {
                throw new Exception("Relation '{$relationship_name}' not loaded in model ".$record::class." when appending attribute '{$append}'. Load it using the 'with' parameter.");
            }

            /** @var Model|null|Collection<int, Model> $current_record */
            $current_record = $current_record->getRelation($relationship_name);
        }

        if ($current_record instanceof Model) {
            $current_record->append($relationship_attributes);

            return;
        }

        if ($current_record instanceof Collection) {
            $current_record->each(function (Model $related_model) use ($relationship_attributes): void {
                $related_model->append($relationship_attributes);
            });
        }
    }
}
