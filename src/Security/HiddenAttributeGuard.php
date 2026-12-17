<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Security;

use BackedEnum;
use Bisual\LaravelShortcuts\CrudRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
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
     * Configuration check for MCP resources: allowlists must not expose hidden fields.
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
            if (self::filterReferencesHidden($root, $attribute, query_database: false)) {
                throw new LogicException("MCP resource for {$model_class} declares the hidden field `{$attribute}` in \$mcp_filterable.");
            }
        }

        foreach ($mcp_with ?? [] as $path) {
            $relations = array_values(array_filter(explode('..', trim($path)), fn (string $part): bool => $part !== ''));

            if (self::walk([$root], $relations, query_database: false) === false) {
                throw new LogicException("MCP resource for {$model_class} declares the hidden relation path `{$path}` in \$mcp_with.");
            }
        }
    }

    public static function isHidden(Model $model, string $name): bool
    {
        if (in_array($name, $model->getHidden(), true)) {
            return true;
        }

        $visible = $model->getVisible();

        return $visible !== [] && ! in_array($name, $visible, true);
    }

    /**
     * Relation candidates of `$model->$name()`: the related model, every possible type of a MorphTo,
     * or null when `$name` is not a relation.
     *
     * @return list<Model>|null
     */
    public static function relatedModels(Model $model, string $name, bool $query_database = true): ?array
    {
        if ($name === '' || ! method_exists($model, $name)) {
            return null;
        }

        try {
            $relation = $model->{$name}();
        } catch (Throwable) {
            return null;
        }

        if (! $relation instanceof Relation) {
            return null;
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
            $relations = array_values(array_filter(explode('..', $segment), fn (string $part): bool => $part !== ''));

            if (self::walk([$root], $relations) === false) {
                self::reject('with', $segment);
            }
        }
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
                if (self::isHidden($model, $attribute)) {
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
        if (self::filterReferencesHidden($root, $key)) {
            self::reject($key, $key);
        }
    }

    /**
     * Filters: `column`, `relation.column`, `rel.rel2.column`, `relation-column`, JSON `column->path`,
     * or a table-qualified `table.column`.
     */
    private static function filterReferencesHidden(Model $root, string $key, bool $query_database = true): bool
    {
        if (str_contains($key, '.')) {
            $parts = explode('.', $key);
            $attribute = (string) array_pop($parts);

            if (self::relatedModels($root, $parts[0], $query_database) === null) {
                // Not a relation: table-qualified column on the root.
                return self::isHidden($root, self::normalize($attribute));
            }

            return self::pathReferencesHidden($root, $parts, $attribute, $query_database);
        }

        if (str_contains($key, '-')) {
            $parts = explode('-', $key);
            $attribute = (string) array_pop($parts);

            if (self::relatedModels($root, $parts[0], $query_database) !== null) {
                return self::pathReferencesHidden($root, $parts, $attribute, $query_database);
            }
        }

        return self::isHidden($root, self::normalize($key));
    }

    /**
     * @param  list<string>  $relations
     */
    private static function pathReferencesHidden(Model $root, array $relations, string $field, bool $query_database = true): bool
    {
        $models = self::walk([$root], $relations, $query_database);

        if ($models === false) {
            return true;
        }

        $field = self::normalize($field);

        if ($models === null) {
            // Some step is not a relation: be conservative and check the root.
            return self::isHidden($root, $field);
        }

        foreach ($models as $model) {
            if (self::isHidden($model, $field)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Follows `$relations` from `$models`. Returns the models at the end of the path,
     * false when a step is a hidden relation, null when a step is not a relation at all.
     *
     * @param  list<Model>  $models
     * @param  list<string>  $relations
     * @return list<Model>|false|null
     */
    private static function walk(array $models, array $relations, bool $query_database = true): array|false|null
    {
        foreach ($relations as $relation) {
            $next = [];
            $found = false;

            foreach ($models as $model) {
                if (self::isHidden($model, $relation)) {
                    return false;
                }

                $related = self::relatedModels($model, $relation, $query_database);

                if ($related === null) {
                    continue;
                }

                $found = true;
                array_push($next, ...$related);
            }

            if (! $found && $models !== []) {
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
