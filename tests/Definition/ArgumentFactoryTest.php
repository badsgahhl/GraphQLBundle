<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Definition;

use Overblog\GraphQLBundle\Definition\Argument;
use Overblog\GraphQLBundle\Definition\ArgumentFactory;
use Overblog\GraphQLBundle\Definition\ArgumentInterface;
use PHPUnit\Framework\TestCase;

use function func_get_args;

final class ArgumentFactoryTest extends TestCase
{
    public function testResolverArgsAreWrapped(): void
    {
        $wrapped = (new ArgumentFactory(Argument::class))->wrapResolverArgs(fn () => func_get_args());

        $received = $wrapped('value', ['foo' => 'bar'], 'context', 'info');
        $this->assertCount(4, $received);
        $this->assertSame('value', $received[0]);
        $this->assertInstanceOf(ArgumentInterface::class, $received[1]);
        $this->assertSame(['foo' => 'bar'], $received[1]->getArrayCopy());
        $this->assertSame('context', $received[2]);
        $this->assertSame('info', $received[3]);
    }

    public function testAlreadyWrappedArgsAreKept(): void
    {
        $args = new Argument(['foo' => 'bar']);
        $wrapped = (new ArgumentFactory(Argument::class))->wrapResolverArgs(fn () => func_get_args());

        $this->assertSame($args, $wrapped('value', $args, 'context', 'info')[1]);
        $this->assertSame($args, $wrapped('value', $args)[1]);
    }

    public function testArgumentCountIsPreserved(): void
    {
        $wrapped = (new ArgumentFactory(Argument::class))->wrapResolverArgs(fn () => func_get_args());

        $this->assertSame([], $wrapped());
        $this->assertSame(['value'], $wrapped('value'));
        $this->assertSame(['value', null], $wrapped('value', null));
        $this->assertSame(['value', null, 'context', 'info'], $wrapped('value', null, 'context', 'info'));

        $received = $wrapped('value', ['a' => 1], 'context', 'info', 'extra');
        $this->assertCount(5, $received);
        $this->assertInstanceOf(ArgumentInterface::class, $received[1]);
        $this->assertSame('extra', $received[4]);

        $received = $wrapped('value', []);
        $this->assertCount(2, $received);
        $this->assertInstanceOf(ArgumentInterface::class, $received[1]);
    }
}
