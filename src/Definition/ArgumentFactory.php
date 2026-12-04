<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Definition;

use Closure;

use function func_get_args;
use function func_num_args;

final class ArgumentFactory
{
    private string $className;

    public function __construct(string $className)
    {
        $this->className = $className;
    }

    public function create(?array $rawArguments): ArgumentInterface
    {
        $className = $this->className;
        /** @var ArgumentInterface $arguments */
        $arguments = new $className();
        $arguments->exchangeArray($rawArguments);

        return $arguments;
    }

    public function wrapResolverArgs(callable $resolver): Closure
    {
        $className = $this->className;

        // Called once per resolved field: the common call shape ($value, $args, $context, $info)
        // is handled without func_get_args() / argument unpacking.
        return static function ($value = null, $args = null, $context = null, $info = null) use ($resolver, $className) {
            if (4 === func_num_args() && null !== $args) {
                if (!$args instanceof ArgumentInterface) {
                    /** @var ArgumentInterface $arguments */
                    $arguments = new $className();
                    $arguments->exchangeArray($args);
                    $args = $arguments;
                }

                return $resolver($value, $args, $context, $info);
            }

            $funcArgs = func_get_args();
            if (isset($funcArgs[1]) && !$funcArgs[1] instanceof ArgumentInterface) {
                /** @var ArgumentInterface $arguments */
                $arguments = new $className();
                $arguments->exchangeArray($funcArgs[1]);
                $funcArgs[1] = $arguments;
            }

            return $resolver(...$funcArgs);
        };
    }
}
