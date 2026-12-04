<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Resolver;

use Closure;
use GraphQL\Type\Definition\InterfaceType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use Overblog\GraphQLBundle\Definition\Builder\TypeFactory;
use Overblog\GraphQLBundle\Definition\LazyFields;
use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\TypeLoadedEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function sprintf;

class TypeResolver extends AbstractResolver
{
    private array $cache = [];
    private ?string $currentSchemaName = null;
    private EventDispatcherInterface $dispatcher;
    private bool $ignoreUnresolvableException = false;

    public function setDispatcher(EventDispatcherInterface $dispatcher): void
    {
        $this->dispatcher = $dispatcher;
    }

    public function setCurrentSchemaName(?string $currentSchemaName): void
    {
        $this->currentSchemaName = $currentSchemaName;
    }

    public function getCurrentSchemaName(): ?string
    {
        return $this->currentSchemaName;
    }

    public function setIgnoreUnresolvableException(bool $ignoreUnresolvableException): void
    {
        $this->ignoreUnresolvableException = $ignoreUnresolvableException;
    }

    /**
     * Registers the generated types: they are instantiated by the type factory when first needed.
     *
     * @param Closure(): TypeFactory $typeFactory returns the type factory, so that it is only created with the first type
     * @param array<string, string>  $classes     type alias => generated class
     */
    public function setGeneratedTypes(Closure $typeFactory, array $classes): void
    {
        $this->setSolutionsFromFactory(
            static fn (string $class): Type => $typeFactory()->create($class),
            $classes,
            ['generated' => true]
        );
    }

    /**
     * @param mixed $solution
     */
    protected function onLoadSolution($solution): void
    {
        $hasFields = ($solution instanceof ObjectType || $solution instanceof InterfaceType) && isset($solution->config['fields']);

        // The same type instance may be loaded again (a type kept in a static property, with a kernel
        // booted again in the same process): the listeners get the fields as they were left the first time.
        if ($hasFields && $solution->config['fields'] instanceof Closure) {
            $solution->config['fields'] = LazyFields::restore($solution->config['fields']);
        }

        if (isset($this->dispatcher)) {
            // @phpstan-ignore-next-line (only for Symfony 4.4)
            $this->dispatcher->dispatch(new TypeLoadedEvent($solution, $this->currentSchemaName), Events::TYPE_LOADED);
        }

        // Done last, once every config processor and type decorator had access to the plain field configs.
        if ($hasFields && $solution->config['fields'] instanceof Closure) {
            $solution->config['fields'] = LazyFields::wrap($solution->config['fields']);
        }
    }

    /**
     * @param string $alias
     */
    public function resolve($alias): ?Type
    {
        if (null === $alias) {
            return null;
        }

        if (!isset($this->cache[$alias])) {
            $type = $this->baseType($alias);
            $this->cache[$alias] = $type;
            if (isset($type->name) && $type->name !== $alias) {
                $this->cache[$type->name] = $type;
            }
        }

        return $this->cache[$alias];
    }

    private function baseType(string $alias): ?Type
    {
        $type = $this->getSolution($alias);
        if (null === $type && !$this->ignoreUnresolvableException) {
            throw new UnresolvableException(
                sprintf('Could not find type with alias "%s". Did you forget to define it?', $alias)
            );
        }

        return $type;
    }

    public function reset(): void
    {
        parent::reset();

        $this->cache = [];
    }

    protected function supportedSolutionClass(): ?string
    {
        return Type::class;
    }
}
