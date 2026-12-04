<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Resolver;

use Psr\Container\ContainerInterface;
use Throwable;

use function array_flip;
use function array_key_exists;
use function array_keys;
use function array_replace;
use function count;

abstract class AbstractResolver implements FluentResolverInterface
{
    /**
     * Solutions registered at runtime with addSolution(): factories until loaded, then instances.
     */
    private array $solutions = [];
    private array $aliases = [];
    private array $solutionOptions = [];
    private array $fullyLoadedSolutions = [];

    /**
     * Solutions known at container compile time. They are described by constant arrays (shared
     * through opcache, no per request cost) and instantiated on demand through a service locator.
     */
    private ?ContainerInterface $solutionsLocator = null;

    /**
     * @var list<ContainerInterface> locators of earlier registrations, when solutions are registered more than once
     */
    private array $previousSolutionsLocators = [];

    /**
     * @var array<string, array<string, mixed>> solution id => options (the "id" option is the service id)
     */
    private array $lazySolutionOptions = [];

    /**
     * @var array<string, mixed> already loaded lazy solutions
     */
    private array $lazySolutions = [];

    /**
     * Solutions known at container compile time that are all created the same way (the generated
     * types). A single map describes them, instead of a service, a locator entry and options each.
     *
     * @var (callable(string): mixed)|null creates a solution from its id
     */
    private $solutionsFactory;

    /**
     * @var array<string, string> alias => solution id
     */
    private array $factorySolutionIds = [];

    /**
     * @var array<string, string>|null solution id => alias, only built when a solution is addressed by its id
     */
    private ?array $factorySolutionAliases = null;

    /**
     * @var array<string, mixed> options shared by the solutions of the factory
     */
    private array $factorySolutionOptions = [];

    /**
     * Registers all the solutions known at compile time in a single call.
     *
     * As with addSolution(), the last registration of an id or of an alias wins: solutions registered
     * before are kept, unless one of the given ones has the same id.
     *
     * @param ContainerInterface                  $locator service locator, indexed by the "id" option
     * @param array<string, array<string, mixed>> $options solution id => options
     * @param array<string, string>               $aliases alias => solution id
     *
     * @return $this
     */
    public function setSolutionsLocator(ContainerInterface $locator, array $options, array $aliases = []): self
    {
        if ([] !== $this->solutions || [] !== $this->lazySolutions) {
            foreach ($options as $id => $solutionOptions) {
                unset($this->solutions[$id], $this->solutionOptions[$id], $this->fullyLoadedSolutions[$id], $this->lazySolutions[$id]);
            }
        }

        if (null !== $this->solutionsLocator) {
            $this->previousSolutionsLocators[] = $this->solutionsLocator;
            $options = array_replace($this->lazySolutionOptions, $options);
        }

        $this->solutionsLocator = $locator;
        $this->lazySolutionOptions = $options;
        // keep the (immutable) compiled array untouched in the common case
        $this->aliases = [] === $this->aliases ? $aliases : array_replace($this->aliases, $aliases);

        return $this;
    }

    /**
     * Registers solutions that are created on demand by one factory, in a single call. They replace
     * the ones of a previous call.
     *
     * Each of them has exactly one alias. As with addSolution(), the last registration of an id or of
     * an alias wins.
     *
     * @param callable(string): mixed $factory creates a solution from its id
     * @param array<string, string>   $ids     alias => solution id
     * @param array<string, mixed>    $options options shared by all these solutions
     *
     * @return $this
     */
    public function setSolutionsFactory(callable $factory, array $ids, array $options = []): self
    {
        foreach ($this->factorySolutionIds as $id) {
            unset($this->lazySolutions[$id]);
        }

        if ([] !== $this->solutions) {
            foreach ($ids as $id) {
                unset($this->solutions[$id], $this->solutionOptions[$id], $this->fullyLoadedSolutions[$id]);
            }
        }
        foreach ($this->aliases as $alias => $id) {
            if (isset($ids[$alias])) {
                unset($this->aliases[$alias]);
            }
        }

        $this->solutionsFactory = $factory;
        $this->factorySolutionIds = $ids;
        $this->factorySolutionAliases = null;
        $this->factorySolutionOptions = $options;

        return $this;
    }

    public function addSolution(string $id, callable $factory, array $aliases = [], array $options = []): self
    {
        $this->fullyLoadedSolutions[$id] = false;
        $this->addAliases($id, $aliases);

        $this->solutions[$id] = $factory;
        $this->solutionOptions[$id] = $options;

        return $this;
    }

    public function hasSolution(string $id): bool
    {
        $id = $this->aliases[$id] ?? $id;

        return isset($this->solutions[$id])
            || isset($this->lazySolutionOptions[$id])
            || isset($this->factorySolutionIds[$id])
            || null !== $this->getFactorySolutionAlias($id);
    }

    /**
     * @return mixed
     */
    public function getSolution(string $id)
    {
        return $this->loadSolution($id);
    }

    public function getSolutions(): array
    {
        return $this->loadSolutions();
    }

    public function getSolutionAliases(string $id): array
    {
        $aliases = array_keys($this->aliases, $id);

        if (null !== ($alias = $this->getFactorySolutionAlias($id)) && !isset($this->aliases[$alias])) {
            $aliases[] = $alias;
        }

        return $aliases;
    }

    public function getAliases(): array
    {
        return [] === $this->factorySolutionIds ? $this->aliases : $this->aliases + $this->factorySolutionIds;
    }

    /**
     * @return mixed
     */
    public function getSolutionOptions(string $id)
    {
        $alias = null;
        if (isset($this->aliases[$id])) {
            $id = $this->aliases[$id];
        } elseif (isset($this->factorySolutionIds[$id])) {
            $alias = $id;
            $id = $this->factorySolutionIds[$id];
        }

        if (isset($this->solutionOptions[$id])) {
            return $this->solutionOptions[$id];
        }

        if (isset($this->lazySolutionOptions[$id])) {
            return $this->lazySolutionOptions[$id];
        }

        if (null !== ($alias ??= $this->getFactorySolutionAlias($id))) {
            return ['id' => $id, 'aliases' => [$alias], 'alias' => $alias] + $this->factorySolutionOptions;
        }

        return [];
    }

    /**
     * @param mixed $solution
     */
    protected function onLoadSolution($solution): void
    {
    }

    /**
     * @return mixed
     */
    private function loadSolution(string $id)
    {
        $fromFactory = false;
        if (isset($this->aliases[$id])) {
            $id = $this->aliases[$id];
        } elseif (isset($this->factorySolutionIds[$id])) {
            $id = $this->factorySolutionIds[$id];
            $fromFactory = true;
        }

        // runtime registered solutions take precedence over compiled ones
        if (isset($this->solutions[$id])) {
            if ($this->fullyLoadedSolutions[$id]) {
                return $this->solutions[$id];
            }
            $loader = $this->solutions[$id];
            $this->solutions[$id] = $solution = $loader();
            $this->onLoadSolution($solution);
            $this->fullyLoadedSolutions[$id] = true;

            return $solution;
        }

        if (isset($this->lazySolutions[$id]) || array_key_exists($id, $this->lazySolutions)) {
            return $this->lazySolutions[$id];
        }

        if (!$fromFactory && isset($this->lazySolutionOptions[$id])) {
            $solution = $this->getSolutionsLocator($serviceId = $this->lazySolutionOptions[$id]['id'] ?? $id)->get($serviceId);
        } elseif ($fromFactory || null !== $this->getFactorySolutionAlias($id)) {
            $solution = ($this->solutionsFactory)($id);
        } else {
            return null;
        }

        // registered before it is announced, a solution may be asked for again while it is
        $this->lazySolutions[$id] = $solution;

        try {
            $this->onLoadSolution($solution);
        } catch (Throwable $e) {
            // not loaded: the next call must not hand out a solution nobody was told about
            unset($this->lazySolutions[$id]);

            throw $e;
        }

        return $solution;
    }

    /**
     * The locator a compiled solution comes from: the last one registered that knows it.
     */
    private function getSolutionsLocator(string $serviceId): ContainerInterface
    {
        /** @var ContainerInterface $locator */
        $locator = $this->solutionsLocator;

        if ([] !== $this->previousSolutionsLocators && !$locator->has($serviceId)) {
            for ($i = count($this->previousSolutionsLocators) - 1; $i >= 0; --$i) {
                if ($this->previousSolutionsLocators[$i]->has($serviceId)) {
                    return $this->previousSolutionsLocators[$i];
                }
            }
        }

        return $locator;
    }

    /**
     * The alias of a solution of the factory, addressed by its id (not the usual way to ask for one).
     */
    private function getFactorySolutionAlias(string $id): ?string
    {
        if ([] === $this->factorySolutionIds) {
            return null;
        }

        $this->factorySolutionAliases ??= array_flip($this->factorySolutionIds);

        return isset($this->factorySolutionAliases[$id]) ? (string) $this->factorySolutionAliases[$id] : null;
    }

    private function addAliases(string $id, array $aliases): void
    {
        foreach ($aliases as $alias) {
            $this->aliases[$alias] = $id;
        }
    }

    /**
     * @return mixed[]
     */
    private function loadSolutions(): array
    {
        $solutions = [];
        foreach ($this->lazySolutionOptions as $name => $options) {
            $solutions[$name] = $this->loadSolution((string) $name);
        }
        foreach ($this->factorySolutionIds as $name) {
            $solutions[$name] = $this->loadSolution($name);
        }
        foreach ($this->solutions as $name => $solution) {
            $solutions[$name] = $this->loadSolution((string) $name);
        }

        return $solutions;
    }
}
