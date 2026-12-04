<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Request;

use GraphQL\Executor\Promise\Adapter\ReactPromiseAdapter;
use GraphQL\Executor\Promise\Adapter\SyncPromiseAdapter;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use Overblog\GraphQLBundle\Definition\Type\ExtensibleSchema;
use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\ExecutorArgumentsEvent;
use Overblog\GraphQLBundle\Executor\Executor;
use Overblog\GraphQLBundle\Request\Executor as RequestExecutor;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;

final class ExecutorTest extends TestCase
{
    protected function getMockedExecutor(): RequestExecutor
    {
        /** @var EventDispatcher&MockObject $dispatcher */
        $dispatcher = $this->getMockBuilder(EventDispatcher::class)->onlyMethods(['dispatch'])->getMock();

        return new RequestExecutor(new Executor(), new ReactPromiseAdapter(), $dispatcher);
    }

    public function testGetSchemaNoSchemaFound(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('At least one schema should be declared.');

        $this->getMockedExecutor()->getSchema('fake');
    }

    /**
     * Two schemas may look the same: listeners are told the name of the one that is executed.
     */
    public function testListenersGetTheNameOfTheExecutedSchema(): void
    {
        $names = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(Events::PRE_EXECUTOR, function (ExecutorArgumentsEvent $event) use (&$names): void {
            $names[] = $event->getSchemaName();
        });
        $createSchema = static fn (): Schema => new ExtensibleSchema(['query' => new ObjectType([
            'name' => 'Query',
            'fields' => ['hello' => ['type' => Type::string(), 'resolve' => static fn () => 'world']],
        ])]);

        $executor = new RequestExecutor(new Executor(), new SyncPromiseAdapter(), $dispatcher);
        $executor->addSchema('first', $createSchema());
        $executor->addSchemaBuilder('second', $createSchema);
        $executor->addSchema('third', $createSchema());

        foreach (['third', 'second', 'first', null] as $name) {
            $result = $executor->execute($name, ['query' => '{ hello }', 'variables' => null]);
            $this->assertSame(['hello' => 'world'], $result->data);
        }

        $this->assertSame(['third', 'second', 'first', 'first'], $names);
    }

    /**
     * An executor may hand out schemas it was not given: the name is the one of a registered schema equal to it.
     */
    public function testASchemaThatIsNotARegisteredInstanceIsStillNamed(): void
    {
        $names = [];
        $dispatcher = new EventDispatcher();
        $dispatcher->addListener(Events::PRE_EXECUTOR, function (ExecutorArgumentsEvent $event) use (&$names): void {
            $names[] = $event->getSchemaName();
        });

        $executor = new class(new Executor(), new SyncPromiseAdapter(), $dispatcher) extends RequestExecutor {
            public function getSchema(?string $name = null): Schema
            {
                return clone parent::getSchema($name);
            }
        };
        $executor->addSchema('main', new ExtensibleSchema(['query' => new ObjectType([
            'name' => 'Query',
            'fields' => ['hello' => ['type' => Type::string(), 'resolve' => static fn () => 'world']],
        ])]));

        $this->assertSame(['hello' => 'world'], $executor->execute('main', ['query' => '{ hello }', 'variables' => null])->data);
        $this->assertSame(['main'], $names);
    }

    public function testGetSchemasName(): void
    {
        $executor = $this->getMockedExecutor();
        $executor->addSchemaBuilder('schema1', function (): void {
        });
        $executor->addSchema('schema2', new Schema([]));

        $this->assertSame($executor->getSchemasNames(), ['schema1', 'schema2']);
    }
}
