<?php

declare(strict_types=1);

namespace Bisual\LaravelShortcuts\Security;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use PhpToken;
use ReflectionIntersectionType;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;

/**
 * Tells whether a model name is a relation without invoking it: a registered dynamic relation, a method
 * declaring a relation return type, or an untyped method whose final statement returns a relation.
 *
 * @internal
 */
final class RelationMethod
{
    private const RELATION_FACTORIES = [
        'hasone', 'hasonethrough', 'hasmany', 'hasmanythrough', 'through', 'belongsto', 'belongstomany',
        'morphone', 'morphmany', 'morphto', 'morphtomany', 'morphedbymany',
    ];

    private const FRAMEWORK_CHAIN_CLASSES = [
        EloquentBuilder::class,
        QueryBuilder::class,
        Relations\BelongsTo::class,
        Relations\BelongsToMany::class,
        Relations\HasOne::class,
        Relations\HasMany::class,
        Relations\HasOneThrough::class,
        Relations\HasManyThrough::class,
        Relations\MorphOne::class,
        Relations\MorphMany::class,
        Relations\MorphTo::class,
        Relations\MorphToMany::class,
    ];

    private const WRITING_BUILDER_MACROS = ['restore', 'restoreorcreate', 'createorrestore'];

    private const FLUENT_FRAMEWORK_METHOD = '/^(?!withsavepointifneeded$|getrelationexistencequery)(?:(?:or)?where\w*|(?:or)?(?:has|doesnthave)(?:morph)?|(?:or)?having\w*|with\w*|select\w*|orderby\w*|groupby\w*|latest\w*|oldest\w*|reorder\w*|union\w*|forpage\w*|morphwith\w*|\w*join(?:where|sub|lateral)?|addselect|inrandomorder|inorderof|distinct|limit|grouplimit|take|skip|offset|ofmany|onlytrashed|using|as|one|chaperone|inverse|when|unless|tap|scopes|on|constrain|lock\w*|sharedlock|useindex|forceindex|ignoreindex|from|fromsub|fromraw|usewritepdo|afterquery|beforequery|timeout)$/';

    private const CONDITIONAL_CHAIN_METHODS = ['when', 'unless'];

    /** @var array<string, bool> */
    private static array $checked_methods = [];

    public static function isRelation(Model $model, string $name): bool
    {
        if (! method_exists($model, $name)) {
            return $model->relationResolver($model::class, $name) !== null;
        }

        return self::$checked_methods[$model::class.'::'.strtolower($name)] ??= self::isRelationEntryPoint($model::class, new ReflectionMethod($model, $name));
    }

    /**
     * @return Relations\Relation<Model, Model, mixed>|null
     */
    public static function resolve(Model $model, string $name): ?Relations\Relation
    {
        if (! self::isRelation($model, $name)) {
            return null;
        }

        $relation = method_exists($model, $name)
            ? $model->{$name}()
            : $model->relationResolver($model::class, $name)($model);

        return $relation instanceof Relations\Relation ? $relation : null;
    }

    /**
     * Whether `Model::__call` would run something for a name the model neither declares nor registers.
     */
    public static function isForwardedToExecutableCode(Model $model, string $name): bool
    {
        if (method_exists($model, $name) || $model->relationResolver($model::class, $name) !== null) {
            return false;
        }

        if (str_starts_with($name, 'through') && method_exists($model, Str::lcfirst(Str::after($name, 'through')))) {
            return true;
        }

        $builder = $model->newQuery();
        $query = $builder->getQuery();

        return $builder->hasMacro($name)
            || $builder::hasGlobalMacro($name)
            || $builder->hasNamedScope($name)
            || self::hasPublicMethod($builder, $name)
            || self::hasPublicMethod($query, $name)
            || $query::hasMacro($name)
            || str_starts_with($name, 'where');
    }

    private static function hasPublicMethod(object $target, string $name): bool
    {
        return method_exists($target, $name) && (new ReflectionMethod($target, $name))->isPublic();
    }

    /**
     * @param  class-string<Model>  $model_class
     */
    private static function isRelationEntryPoint(string $model_class, ReflectionMethod $method): bool
    {
        return $method->isPublic()
            && $method->getNumberOfRequiredParameters() === 0
            && self::returnsRelation($model_class, $method);
    }

    /**
     * @param  class-string<Model>  $model_class
     * @param  list<string>  $visited_methods
     */
    private static function returnsRelation(string $model_class, ReflectionMethod $method, array $visited_methods = []): bool
    {
        $visit = strtolower($method->getDeclaringClass()->getName().'::'.$method->getName());

        if ($method->isStatic() || $method->getDeclaringClass()->getName() === Model::class || in_array($visit, $visited_methods, true)) {
            return false;
        }

        $return_type = $method->getReturnType();

        if (self::declaresOnlyRelations($return_type)) {
            return true;
        }

        if ($return_type !== null && ! self::canBeSatisfiedByRelation($return_type)) {
            return false;
        }

        $visited_methods[] = $visit;
        $body = self::bodyTokens($method);
        $return_position = self::finalReturnPosition($body);

        if ($return_position === null) {
            return false;
        }

        $position = $return_position + 1;
        $returned = $body[$position] ?? null;

        if ($returned !== null && $returned->is(T_VARIABLE) && $returned->text !== '$this') {
            return self::fluentCallsEnd($body, $position + 1) === count($body) - 1
                && self::holdsRelation($body, $returned->text, $model_class, $method, $visited_methods);
        }

        $end = self::relationChainEnd($body, $position, $model_class, $method, $visited_methods);

        return $end !== null && ($end === count($body) - 1 || $body[$end]->is(T_COALESCE));
    }

    /**
     * True when `$variable` is assigned a relation chain, and every other assignment to it only extends it.
     *
     * @param  list<PhpToken>  $body
     * @param  class-string<Model>  $model_class
     * @param  list<string>  $visited_methods
     */
    private static function holdsRelation(array $body, string $variable, string $model_class, ReflectionMethod $method, array $visited_methods): bool
    {
        $is_assigned_a_relation = false;

        foreach ($body as $position => $token) {
            if ($token->text !== $variable || ($body[$position + 1]->text ?? '') !== '=') {
                continue;
            }

            $is_extension = ($body[$position + 2]->text ?? '') === $variable;
            $end = $is_extension
                ? self::fluentCallsEnd($body, $position + 3)
                : self::relationChainEnd($body, $position + 2, $model_class, $method, $visited_methods);

            if ($end === null || ($body[$end]->text !== ';' && ! $body[$end]->is(T_COALESCE))) {
                return false;
            }

            $is_assigned_a_relation = $is_assigned_a_relation || ! $is_extension;
        }

        return $is_assigned_a_relation;
    }

    /**
     * Position after `$this->relation(...)->fluent(...)` (or `parent::`), null when it is not such a chain.
     *
     * @param  list<PhpToken>  $body
     * @param  class-string<Model>  $model_class
     * @param  list<string>  $visited_methods
     */
    private static function relationChainEnd(array $body, int $position, string $model_class, ReflectionMethod $method, array $visited_methods): ?int
    {
        $receiver = strtolower($body[$position]->text ?? '');
        $operator = $body[$position + 1]->text ?? '';

        $target_class = match (true) {
            $receiver === '$this' && $operator === '->' => $model_class,
            $receiver === 'parent' && $operator === '::' => get_parent_class($method->getDeclaringClass()->getName()),
            default => false,
        };

        $root_name = $body[$position + 2]->text ?? '';

        if ($target_class === false || ! method_exists($target_class, $root_name)) {
            return null;
        }

        $root = new ReflectionMethod($target_class, $root_name);
        $is_factory = $root->getDeclaringClass()->getName() === Model::class && in_array(strtolower($root_name), self::RELATION_FACTORIES, true);

        if (! $is_factory && ! self::returnsRelation($model_class, $root, $visited_methods)) {
            return null;
        }

        $arguments_end = self::argumentsEnd($body, $position + 3);

        return $arguments_end === null ? null : self::fluentCallsEnd($body, $arguments_end);
    }

    /**
     * @param  list<PhpToken>  $body
     */
    private static function fluentCallsEnd(array $body, int $position): ?int
    {
        while (($body[$position]->text ?? '') === '->') {
            $name = strtolower($body[$position + 1]->text ?? '');
            $arguments_end = self::argumentsEnd($body, $position + 2);

            if ($arguments_end === null || ! self::keepsTheRelation($name)) {
                return null;
            }

            if (in_array($name, self::CONDITIONAL_CHAIN_METHODS, true) && ! self::keepsTheRelationThroughout($body, $position + 2, $arguments_end)) {
                return null;
            }

            $position = $arguments_end;
        }

        return isset($body[$position]) ? $position : null;
    }

    /**
     * Every `->name(` call between both positions, closures included.
     *
     * @param  list<PhpToken>  $body
     */
    private static function keepsTheRelationThroughout(array $body, int $start, int $end): bool
    {
        for ($position = $start; $position < $end; $position++) {
            if (! $body[$position]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
                continue;
            }

            $name = $body[$position + 1]->text;
            $is_call = ($body[$position + 2]->text ?? '') === '(';

            if ($name === '{' || ($is_call && ! self::keepsTheRelation(strtolower($name)))) {
                return false;
            }
        }

        return true;
    }

    /**
     * Names unknown to the framework are local scopes or macros.
     */
    private static function keepsTheRelation(string $name): bool
    {
        if (preg_match(self::FLUENT_FRAMEWORK_METHOD, $name) === 1) {
            return true;
        }

        if (in_array($name, self::WRITING_BUILDER_MACROS, true)) {
            return false;
        }

        foreach (self::FRAMEWORK_CHAIN_CLASSES as $framework_class) {
            if (method_exists($framework_class, $name)) {
                return false;
            }
        }

        return preg_match('/^\w+$/', $name) === 1;
    }

    /**
     * @param  list<PhpToken>  $body
     */
    private static function argumentsEnd(array $body, int $position): ?int
    {
        if (($body[$position]->text ?? '') !== '(') {
            return null;
        }

        $depth = 0;

        for ($total = count($body); $position < $total; $position++) {
            $depth += self::nestingChange($body[$position]);

            if ($depth === 0) {
                return $position + 1;
            }
        }

        return null;
    }

    /**
     * Position of the `return` that is the last top-level statement of the body.
     *
     * @param  list<PhpToken>  $body
     */
    private static function finalReturnPosition(array $body): ?int
    {
        $depth = 0;
        $return_position = null;

        foreach ($body as $position => $token) {
            if ($depth === 0 && $token->is(T_RETURN) && in_array($body[$position - 1]->text ?? ';', [';', '{', '}'], true)) {
                $return_position = $position;
            }

            $depth += self::nestingChange($token);
        }

        if ($return_position === null) {
            return null;
        }

        for ($position = $return_position, $total = count($body); $position < $total; $position++) {
            $depth += self::nestingChange($body[$position]);

            if ($depth === 0 && $body[$position]->text === ';') {
                return $position === $total - 1 ? $return_position : null;
            }
        }

        return null;
    }

    private static function nestingChange(PhpToken $token): int
    {
        if ($token->is([T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE]) || in_array($token->text, ['(', '[', '{'], true)) {
            return 1;
        }

        return in_array($token->text, [')', ']', '}'], true) ? -1 : 0;
    }

    /**
     * Tokens between the braces of the method, without whitespace and comments.
     *
     * @return list<PhpToken>
     */
    private static function bodyTokens(ReflectionMethod $method): array
    {
        $tokens = self::fileTokens((string) $method->getFileName());
        $name = strtolower($method->getName());
        $body = [];
        $is_declared = false;
        $depth = 0;

        foreach ($tokens as $position => $token) {
            if ($token->line < $method->getStartLine() || $token->line > $method->getEndLine()) {
                continue;
            }

            if (! $is_declared) {
                $previous = $tokens[$position - 1]->text ?? '';
                $before_previous = $tokens[$position - 2]->text ?? '';
                $is_declared = strtolower($token->text) === $name
                    && (strtolower($previous) === 'function' || ($previous === '&' && strtolower($before_previous) === 'function'));

                continue;
            }

            $change = self::nestingChange($token);

            if ($depth === 0) {
                if ($token->text === '{') {
                    $depth = 1;
                }

                continue;
            }

            $depth += $change;

            if ($depth === 0) {
                return $body;
            }

            $body[] = $token;
        }

        return [];
    }

    /**
     * @return list<PhpToken>
     */
    private static function fileTokens(string $file): array
    {
        if (! is_file($file)) {
            return [];
        }

        return array_values(array_filter(
            PhpToken::tokenize((string) file_get_contents($file)),
            fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
    }

    private static function declaresOnlyRelations(?ReflectionType $type): bool
    {
        $members = $type instanceof ReflectionUnionType ? $type->getTypes() : array_filter([$type]);
        $members = array_filter($members, fn (ReflectionType $member): bool => ! ($member instanceof ReflectionNamedType && $member->getName() === 'null'));

        foreach ($members as $member) {
            if (array_filter(self::namedTypes($member), fn (ReflectionNamedType $named_type): bool => self::isRelationClass($named_type)) === []) {
                return false;
            }
        }

        return $members !== [];
    }

    private static function isRelationClass(ReflectionNamedType $type): bool
    {
        return is_a($type->getName(), Relations\Relation::class, true);
    }

    private static function canBeSatisfiedByRelation(ReflectionType $type): bool
    {
        foreach (self::namedTypes($type) as $named_type) {
            if (in_array($named_type->getName(), ['mixed', 'object'], true) || self::isRelationClass($named_type) || is_a(Relations\Relation::class, $named_type->getName(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<ReflectionNamedType>
     */
    private static function namedTypes(?ReflectionType $type): array
    {
        $types = $type instanceof ReflectionUnionType || $type instanceof ReflectionIntersectionType ? $type->getTypes() : [$type];

        return array_values(array_filter($types, fn (mixed $candidate): bool => $candidate instanceof ReflectionNamedType));
    }
}
