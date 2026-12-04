<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Resolver;

use Psr\Container\ContainerInterface;
use Throwable;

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

        return isset($this->solutions[$id]) || isset($this->lazySolutionOptions[$id]);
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
        return array_keys($this->aliases, $id);
    }

    public function getAliases(): array
    {
        return $this->aliases;
    }

    /**
     * @return mixed
     */
    public function getSolutionOptions(string $id)
    {
        $id = $this->aliases[$id] ?? $id;

        return $this->solutionOptions[$id] ?? $this->lazySolutionOptions[$id] ?? [];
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
        $id = $this->aliases[$id] ?? $id;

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

        if (!isset($this->lazySolutionOptions[$id])) {
            return null;
        }

        $solution = $this->getSolutionsLocator($serviceId = $this->lazySolutionOptions[$id]['id'] ?? $id)->get($serviceId);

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
        foreach ($this->solutions as $name => $solution) {
            $solutions[$name] = $this->loadSolution((string) $name);
        }

        return $solutions;
    }
}
