<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Definition;

use GraphQL\Type\Definition\ResolveInfo;
use GraphQL\Type\Definition\Type;
use Overblog\GraphQLBundle\Resolver\FluentResolverInterface;
use Overblog\GraphQLBundle\Validator\InputValidator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Container for special services to be passed to all generated types.
 */
final class GraphQLServices extends ServiceLocator
{
    // Resolved once: these are hit for every resolved field / type reference. Whatever services were
    // registered under these names, they only have to offer resolve().

    /** @var FluentResolverInterface|null */
    private $queryResolver;

    /** @var FluentResolverInterface|null */
    private $mutationResolver;

    /** @var FluentResolverInterface|null */
    private $typeResolver;

    /**
     * @param mixed ...$args
     *
     * @return mixed
     */
    public function query(string $alias, ...$args)
    {
        return ($this->queryResolver ??= $this->get('queryResolver'))->resolve([$alias, $args]);
    }

    /**
     * @param mixed ...$args
     *
     * @return mixed
     */
    public function mutation(string $alias, ...$args)
    {
        return ($this->mutationResolver ??= $this->get('mutationResolver'))->resolve([$alias, $args]);
    }

    /**
     * @phpstan-template T of Type
     *
     * @phpstan-param class-string<T> $typeName
     *
     * @phpstan-return ?T
     */
    public function getType(string $typeName): ?Type
    {
        return ($this->typeResolver ??= $this->get('typeResolver'))->resolve($typeName);
    }

    /**
     * Creates an instance of InputValidator
     *
     * @param mixed $value
     * @param mixed $context
     */
    public function createInputValidator($value, ArgumentInterface $args, $context, ResolveInfo $info): InputValidator
    {
        return $this->get('input_validator_factory')->create(
            new ResolverArgs($value, $args, $context, $info)
        );
    }
}
