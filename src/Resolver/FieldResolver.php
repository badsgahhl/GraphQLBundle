<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Resolver;

use Closure;
use GraphQL\Type\Definition\ResolveInfo;

use function is_array;
use function is_callable;
use function is_object;
use function str_replace;

final class FieldResolver
{
    /**
     * Allowed method prefixes
     */
    private const PREFIXES = ['get', 'is', 'has', ''];

    /**
     * @var array<class-string, array<string, string>>
     */
    private static array $accessors = [];

    /**
     * @param mixed $parentValue
     * @param mixed $args
     * @param mixed $context
     *
     * @return mixed|null
     */
    public function __invoke($parentValue, $args, $context, ResolveInfo $info)
    {
        $fieldName = $info->fieldName;
        $value = static::valueFromObjectOrArray($parentValue, $fieldName);

        return $value instanceof Closure ? $value($parentValue, $args, $context, $info) : $value;
    }

    /**
     * @param object|array $objectOrArray
     *
     * @return mixed|null
     */
    public static function valueFromObjectOrArray($objectOrArray, string $fieldName)
    {
        if (is_array($objectOrArray)) {
            return $objectOrArray[$fieldName] ?? null;
        }

        if (is_object($objectOrArray)) {
            // The accessor only depends on the class: resolve it once instead of probing
            // up to 4 method names for every single value (lists of entities).
            $method = self::$accessors[$objectOrArray::class][$fieldName] ??= self::findAccessor($objectOrArray, $fieldName);

            if ('' !== $method) {
                return $objectOrArray->$method();
            }

            if (isset($objectOrArray->$fieldName)) {
                return $objectOrArray->$fieldName;
            }
        }

        return null;
    }

    /**
     * @return string the accessor method name or an empty string if there is none
     */
    private static function findAccessor(object $object, string $fieldName): string
    {
        $name = str_replace('_', '', $fieldName);

        foreach (self::PREFIXES as $prefix) {
            if (is_callable([$object, $prefix.$name])) {
                return $prefix.$name;
            }
        }

        return '';
    }
}
