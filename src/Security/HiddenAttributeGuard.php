<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Security;

use BackedEnum;
use Bisual\LaravelShortcuts\CrudRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Throwable;

/**
 * Rejects query parameters that reference hidden attributes or hidden relations.
 *
 * A hidden attribute never appears in the JSON, but without this guard it could still be used as an
 * oracle (filter or order by it), selected, eager-loaded or appended. This applies to every parameter
 * that reaches {@see CrudRepository::index()} / {@see CrudRepository::show()} — HTTP and MCP alike:
 * `select`, `order_by`, `with`, `append`, column filters and `relation.attribute` filters/constraints.
 *
 * "Hidden" means listed in the model's `$hidden`, or missing from `$visible` when the model uses it.
 * Relations are checked level by level; a MorphTo is checked against every type it can point to.
 *
 * Code that loads data on purpose (`->with()` in a repository, `makeVisible()`) is not affected.
 * Internal calls that really need it can opt out with {@see self::bypass()}.
 */
final class HiddenAttributeGuard
{
    private static int $bypass_depth = 0;

    /** Reserved parameters that are not column filters. */
    private const NON_FILTER_PARAMS = [
        'search', 'with', 'without', 'append', 'order_by', 'order_by_direction', 'page', 'per_page',
        'limit', 'scopes', 'select', 'id', 'total',
    ];

    /**
     * Runs the callback without the guard (for trusted internal calls only).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function bypass(callable $callback): mixed
    {
        self::$bypass_depth++;

        try {
            return $callback();
        } finally {
            self::$bypass_depth--;
        }
    }

    /**
     * @param  class-string<Model>  $model_class
     * @param  array<array-key, mixed>  $params
     *
     * @throws ValidationException
     * @throws LogicException when the model declares a hidden field as searchable
     */
    public static function assertQueryable(string $model_class, array $params): void
    {
        if (self::$bypass_depth > 0) {
            return;
        }

        $root = new $model_class;

        self::assertSearchableIsNotHidden($root);

        foreach ($params as $key => $value) {
            $key = (string) $key;

            if (! is_string($value) && ! is_int($value) && ! is_bool($value) && ! $value instanceof BackedEnum && $value !== null) {
                $value = null;
            }

            match ($key) {
                'with' => self::checkWith($root, (string) $value),
                'select' => self::checkSelect($root, (string) $value),
                'order_by' => self::checkOrderBy($root, (string) $value),
                'append' => self::checkAppend($root, (string) $value),
                default => in_array($key, self::NON_FILTER_PARAMS, true) ? null : self::checkFilter($root, $key),
            };
        }
    }

    /**
     * Configuration check for MCP resources: allowlists must not expose hidden fields. Declarations are compared
     * literally; what a request asks for is always checked by {@see self::assertQueryable()}.
     *
     * @param  class-string<Model>  $model_class
     * @param  list<string>|null  $mcp_with
     * @param  list<string>|null  $mcp_filterable
     *
     * @throws LogicException
     */
    public static function assertMcpConfiguration(string $model_class, ?array $mcp_with, ?array $mcp_filterable): void
    {
        $root = new $model_class;

        foreach ($mcp_filterable ?? [] as $attribute) {
            if (self::filterReferencesHidden($root, $attribute, query_database: false, is_mcp_declaration: true)) {
                throw new LogicException("MCP resource for {$model_class} declares the hidden field `{$attribute}` in \$mcp_filterable.");
            }
        }

        foreach ($mcp_with ?? [] as $path) {
            $relations = array_values(array_filter(explode('..', trim($path)), fn (string $part): bool => $part !== ''));

            if (self::walk([$root], $relations, query_database: false, is_mcp_declaration: true) === false) {
                throw new LogicException("MCP resource for {$model_class} declares the hidden relation path `{$path}` in \$mcp_with.");
            }
        }
    }

    public static function isHidden(Model $model, string $name, bool $ignore_case = true): bool
    {
        $comparable = fn (string $attribute): string => $ignore_case ? mb_strtolower($attribute) : $attribute;
        $visible = $model->getVisible();

        return in_array($comparable($name), array_map($comparable, $model->getHidden()), true)
            || ($visible !== [] && ! in_array($comparable($name), array_map($comparable, $visible), true));
    }

    /**
     * Eloquent resolves `secret_preview`, `secretPreview` and `secret-preview` to the same accessor.
     */
    public static function isHiddenAccessor(Model $model, string $name): bool
    {
        $accessor_name = fn (string $attribute): string => mb_strtolower(Str::studly($attribute));

        return self::isHidden($model, $name)
            || in_array($accessor_name($name), array_map($accessor_name, $model->getHidden()), true);
    }

    /**
     * Relation candidates of `$model->$name()`: the related model, every possible type of a MorphTo,
     * or null when `$name` is not a relation.
     *
     * @return list<Model>|null
     */
    public static function relatedModels(Model $model, string $name, bool $query_database = true, bool $is_mcp_declaration = false): ?array
    {
        if ($is_mcp_declaration && ! method_exists($model, $name)) {
            return null;
        }

        $related = self::followStep($model, $name, $query_database);

        return $related === false ? null : $related;
    }

    /**
     * False when `$name` is a method that is not a relation; null when it is unresolved: no such method
     * or dynamic relation, or the relation cannot be built.
     *
     * @return list<Model>|false|null
     */
    private static function followStep(Model $model, string $name, bool $query_database): array|false|null
    {
        if (! RelationMethod::isRelation($model, $name)) {
            return method_exists($model, $name) ? false : null;
        }

        try {
            $relation = RelationMethod::resolve($model, $name);
        } catch (Throwable) {
            return null;
        }

        if ($relation === null) {
            return false;
        }

        if (! $relation instanceof MorphTo) {
            return [$relation->getRelated()];
        }

        /** @var list<string> $classes */
        $classes = array_values(Relation::morphMap());

        if ($query_database) {
            try {
                foreach ($model->newModelQuery()->distinct()->pluck($relation->getMorphType())->filter() as $type) {
                    $type = $type instanceof BackedEnum ? (string) $type->value : (string) $type;
                    $classes[] = Relation::getMorphedModel($type) ?? $type;
                }
            } catch (Throwable) {
                // Table missing or not reachable: rely on the morph map only.
            }
        }

        $models = [];

        foreach (array_unique($classes) as $class) {
            if (class_exists($class) && is_subclass_of($class, Model::class)) {
                $models[] = new $class;
            }
        }

        return $models;
    }

    private static function assertSearchableIsNotHidden(Model $root): void
    {
        /** @var list<string>|null $searchable */
        $searchable = get_object_vars($root)['searchable'] ?? null;

        foreach ($searchable ?? [] as $field) {
            if (self::filterReferencesHidden($root, $field, query_database: false)) {
                throw new LogicException($root::class." declares the hidden field `{$field}` in \$searchable.");
            }
        }
    }

    private static function checkWith(Model $root, string $with): void
    {
        foreach (self::csv($with) as $segment) {
            if (! self::isLoadable($root, $segment)) {
                self::reject('with', $segment);
            }
        }
    }

    /**
     * Every name that reaches Eloquent must be a visible relation, or one that the models lacking it cannot
     * execute. The first step of a `..` group after a MorphTo is exempt: CrudRepository filters it by type.
     */
    private static function isLoadable(Model $root, string $segment): bool
    {
        $models = [$root];
        $follows_morph_to = false;

        foreach (explode('..', $segment) as $group) {
            $steps = explode('.', $group);
            $previous_models = $models;

            foreach ($steps as $position => $step) {
                $is_filtered_by_type = $position === 0 && $follows_morph_to;
                $resolved = self::walk($models, [$step], reject_forwarded: ! $is_filtered_by_type);

                if ($resolved === null) {
                    return $is_filtered_by_type;
                }

                if ($resolved === false) {
                    return false;
                }

                $previous_models = $models;
                $models = $resolved;
            }

            $follows_morph_to = count($steps) === 1 && self::isAlwaysMorphTo($previous_models, $steps[0]);
        }

        return true;
    }

    /**
     * True when at least one model resolves `$name` and every one that does resolves it as a MorphTo.
     *
     * @param  list<Model>  $models
     */
    private static function isAlwaysMorphTo(array $models, string $name): bool
    {
        $resolves_as_morph_to = false;

        foreach ($models as $model) {
            try {
                $relation = RelationMethod::resolve($model, $name);
            } catch (Throwable) {
                continue;
            }

            if ($relation === null) {
                continue;
            }

            if (! $relation instanceof MorphTo) {
                return false;
            }

            $resolves_as_morph_to = true;
        }

        return $resolves_as_morph_to;
    }

    /**
     * `a|b` on the root, `rel..rel2.a|b` on a relation.
     */
    private static function checkSelect(Model $root, string $select): void
    {
        foreach (self::csv($select) as $segment) {
            [$relations, $fields] = self::splitNestedField($segment);

            foreach (explode('|', $fields) as $field) {
                if (self::pathReferencesHidden($root, $relations, $field)) {
                    self::reject('select', $field);
                }
            }
        }
    }

    /**
     * `field:dir` on the root, `rel..rel2.field:dir` on a relation.
     */
    private static function checkOrderBy(Model $root, string $order_by): void
    {
        foreach (self::csv($order_by) as $segment) {
            [$relations, $field] = self::splitNestedField($segment);
            $field = explode(':', $field)[0];

            if (self::pathReferencesHidden($root, $relations, $field)) {
                self::reject('order_by', $field);
            }
        }
    }

    /**
     * `accessor` on the root, `rel.rel2.accessor` on loaded relations. Must be a real, visible accessor.
     */
    private static function checkAppend(Model $root, string $append): void
    {
        foreach (self::csv($append) as $segment) {
            $parts = explode('.', $segment);
            $attribute = (string) array_pop($parts);

            $models = self::walk([$root], $parts);

            if ($models === false) {
                self::reject('append', $segment);
            }

            if ($models === null || $models === []) {
                continue; // Unknown relation: CrudRepository reports it.
            }

            $is_accessor = false;

            foreach ($models as $model) {
                if (self::isHiddenAccessor($model, $attribute)) {
                    self::reject('append', $attribute);
                }

                if ($model->hasGetMutator($attribute) || $model->hasAttributeGetMutator($attribute)) {
                    $is_accessor = true;
                }
            }

            if (! $is_accessor) {
                self::reject('append', $attribute);
            }
        }
    }

    private static function checkFilter(Model $root, string $key): void
    {
        if (self::filterReferencesHidden($root, $key, reject_unresolved: true)) {
            self::reject($key, $key);
        }
    }

    /**
     * Filters: `column`, `relation.column`, `rel.rel2.column`, `relation-column`, JSON `column->path`,
     * or a table-qualified `table.column`.
     */
    private static function filterReferencesHidden(Model $root, string $key, bool $query_database = true, bool $reject_unresolved = false, bool $is_mcp_declaration = false): bool
    {
        if (str_contains($key, '.')) {
            $parts = explode('.', $key);
            $attribute = (string) array_pop($parts);

            if (self::relatedModels($root, $parts[0], $query_database, $is_mcp_declaration) === null) {
                // Not a relation: table-qualified column on the root.
                return self::isHidden($root, self::normalize($attribute), ignore_case: ! $is_mcp_declaration);
            }

            return self::pathReferencesHidden($root, $parts, $attribute, $query_database, $reject_unresolved, $is_mcp_declaration);
        }

        if (str_contains($key, '-')) {
            $parts = explode('-', $key);
            $attribute = (string) array_pop($parts);

            if (self::relatedModels($root, $parts[0], $query_database, $is_mcp_declaration) !== null) {
                return self::pathReferencesHidden($root, $parts, $attribute, $query_database, $reject_unresolved, $is_mcp_declaration);
            }
        }

        return self::isHidden($root, self::normalize($key), ignore_case: ! $is_mcp_declaration);
    }

    /**
     * @param  list<string>  $relations
     */
    private static function pathReferencesHidden(Model $root, array $relations, string $field, bool $query_database = true, bool $reject_unresolved = false, bool $is_mcp_declaration = false): bool
    {
        $models = self::walk([$root], $relations, $query_database, is_mcp_declaration: $is_mcp_declaration);

        if ($models === false || ($models === null && $reject_unresolved)) {
            return true;
        }

        $field = self::normalize($field);

        if ($models === null) {
            // Some step is not a relation: be conservative and check the root.
            return self::isHidden($root, $field, ignore_case: ! $is_mcp_declaration);
        }

        foreach ($models as $model) {
            if (self::isHidden($model, $field, ignore_case: ! $is_mcp_declaration)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Follows `$relations` from `$models`. Returns the models at the end of the path,
     * false when a step is hidden or names a method that is not a relation, null when a step
     * is unresolved on every model. With `$reject_forwarded`, also false when a model lacking the step
     * would execute it. Configuration checks (`$query_database` false) only care about hidden steps.
     *
     * @param  list<Model>  $models
     * @param  list<string>  $relations
     * @return list<Model>|false|null
     */
    private static function walk(array $models, array $relations, bool $query_database = true, bool $reject_forwarded = false, bool $is_mcp_declaration = false): array|false|null
    {
        foreach ($relations as $relation) {
            $next = [];
            $found = false;

            foreach ($models as $model) {
                if (self::isHidden($model, $relation, ignore_case: ! $is_mcp_declaration)) {
                    return false;
                }

                $related = $query_database
                    ? self::followStep($model, $relation, $query_database)
                    : self::relatedModels($model, $relation, $query_database, $is_mcp_declaration);

                if ($related === false) {
                    return false;
                }

                if ($related === null) {
                    if ($reject_forwarded && RelationMethod::isForwardedToExecutableCode($model, $relation)) {
                        return false;
                    }

                    continue;
                }

                $found = true;
                array_push($next, ...$related);
            }

            if (! $found) {
                return null;
            }

            $models = $next;
        }

        return $models;
    }

    /**
     * Splits `rel..rel2.field` into [[rel, rel2], field]; a plain `field` into [[], field].
     *
     * @return array{0: list<string>, 1: string}
     */
    private static function splitNestedField(string $segment): array
    {
        $steps = explode('..', $segment);
        $last = (string) array_pop($steps);

        if (! str_contains($last, '.')) {
            return [array_values($steps), $last];
        }

        [$relation, $field] = explode('.', $last, 2);
        $steps[] = $relation;

        return [array_values($steps), $field];
    }

    /**
     * `table.column as alias` / `column->json.path` → `column`.
     */
    private static function normalize(string $field): string
    {
        $field = trim($field);
        $field = (string) preg_split('/\s+/', $field)[0];
        $field = explode('->', $field)[0];

        if (str_contains($field, '.')) {
            $field = substr($field, (int) strrpos($field, '.') + 1);
        }

        return trim($field, '"`[] ');
    }

    /**
     * @return list<string>
     */
    private static function csv(string $value): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $part): bool => $part !== ''));
    }

    private static function reject(string $param, string $field): never
    {
        throw ValidationException::withMessages([
            $param => "Field `{$field}` is not queryable.",
        ]);
    }
}
