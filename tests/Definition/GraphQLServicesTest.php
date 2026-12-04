<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Definition;

use GraphQL\Type\Definition\Type;
use Overblog\GraphQLBundle\Definition\GraphQLServices;
use PHPUnit\Framework\TestCase;

use function array_unique;
use function array_values;

final class GraphQLServicesTest extends TestCase
{
    /**
     * The resolvers are whatever services were registered under their names: they only have to resolve.
     */
    public function testResolversOnlyHaveToResolve(): void
    {
        $fetched = [];
        $resolver = static function (string $name) use (&$fetched) {
            return static function () use ($name, &$fetched) {
                $fetched[] = $name;

                return new class($name) {
                    private string $name;

                    public function __construct(string $name)
                    {
                        $this->name = $name;
                    }

                    /**
                     * @param mixed $input
                     *
                     * @return mixed
                     */
                    public function resolve($input)
                    {
                        return 'typeResolver' === $this->name ? Type::string() : [$this->name, $input];
                    }
                };
            };
        };

        $services = new GraphQLServices([
            'queryResolver' => $resolver('queryResolver'),
            'mutationResolver' => $resolver('mutationResolver'),
            'typeResolver' => $resolver('typeResolver'),
        ]);
        $this->assertSame([], $fetched);

        for ($i = 0; $i < 2; ++$i) {
            $this->assertSame(['queryResolver', ['hello', ['you', 2]]], $services->query('hello', 'you', 2));
            $this->assertSame(['mutationResolver', ['bye', []]], $services->mutation('bye'));
            // a type name, where the docblock of getType() asks for a class name
            // @phpstan-ignore-next-line
            $this->assertSame(Type::string(), $services->getType('String'));
        }

        $this->assertSame(['queryResolver', 'mutationResolver', 'typeResolver'], array_values(array_unique($fetched)));
    }
}
