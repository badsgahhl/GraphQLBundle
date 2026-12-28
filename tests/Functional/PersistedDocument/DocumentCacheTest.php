<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use GraphQL\Executor\ExecutionResult;
use GraphQL\Validator\DocumentValidator;
use GraphQL\Validator\Rules\CustomValidationRule;
use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\ExecutorArgumentsEvent;
use Overblog\GraphQLBundle\Executor\ExecutorInterface;
use Overblog\GraphQLBundle\Request\Executor;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function array_fill;
use function array_filter;
use function count;
use function is_array;
use function unserialize;

final class DocumentCacheTest extends PersistedDocumentTestCase
{
    private int $ruleRuns = 0;

    public function testRegisteredDocumentsAreStoredByTheFirstRequestForEachSchema(): void
    {
        $client = self::client('enforce');
        $id = self::hash('Hello');

        for ($i = 0; $i < 2; ++$i) {
            $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['documentId' => $id]));
            $this->assertBody(['data' => ['hello' => 42]], self::postJson($client, ['documentId' => $id], '/graphql/internal'));
            $this->assertSame(2, self::countCachedDocuments());
        }

        // rejected documents leave nothing
        self::postJson($client, ['query' => '{ adHoc: hello }']);
        self::postJson($client, ['query' => '{ adHoc: hello }']);
        $this->assertSame(2, self::countEntries());
    }

    public function testDocumentsOfClientsAreStoredTheSecondTime(): void
    {
        $client = self::client('allow');

        foreach ([0, 1] as $count) {
            self::postJson($client, ['query' => '{ adHoc: hello }']);
            $this->assertSame($count, self::countCachedDocuments());
        }
    }

    /**
     * Listeners see the text of the document, and may replace it.
     */
    public function testListenersAreGivenTheDocument(): void
    {
        $client = self::client('enforce');
        $documents = [];
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get('event_dispatcher');
        $dispatcher->addListener(Events::PRE_EXECUTOR, static function (ExecutorArgumentsEvent $event) use (&$documents): void {
            $documents[] = $event->getRequestString();
            $event->setRequestString('{ replaced: hello }');
        });

        $this->assertBody(['data' => ['replaced' => 'world']], self::postJson($client, ['documentId' => self::hash('Hello')]));
        $this->assertSame([self::document('Hello')], $documents);
        // not a registered document
        $this->assertSame(0, self::countCachedDocuments());
    }

    /**
     * A rule added by a listener may depend on anything: it runs on every request, registered or not.
     */
    public function testRulesAddedByListenersRunOnEveryRequest(): void
    {
        $client = self::client('enforce');
        $rule = new CustomValidationRule('listener', function (): array {
            ++$this->ruleRuns;

            return [];
        });
        $documents = [];
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get('event_dispatcher');
        $dispatcher->addListener(Events::PRE_EXECUTOR, static function (ExecutorArgumentsEvent $event) use (&$documents, $rule): void {
            $documents[] = $event->getRequestString();
            DocumentValidator::addRule($rule);
        });

        try {
            for ($i = 1; $i <= 4; ++$i) {
                $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, self::apollo(self::hash('Hello'))));
                $this->assertSame($i, $this->ruleRuns);
                $this->assertSame(1, self::countCachedDocuments());
            }
        } finally {
            DocumentValidator::removeRule($rule);
        }
        $this->assertSame(array_fill(0, 4, self::document('Hello')), $documents);
    }

    /**
     * The interface of the executor is the same: it is given a string.
     */
    public function testCustomExecutor(): void
    {
        $client = self::client('enforce');
        $executor = $this->createMock(ExecutorInterface::class);
        $executor->expects($this->once())
            ->method('execute')
            ->with($this->anything(), $this->anything(), self::document('Hello'))
            ->willReturn(new ExecutionResult(['custom' => true]));
        /** @var Executor $requestExecutor */
        $requestExecutor = static::getContainer()->get('overblog_graphql.request_executor');
        $requestExecutor->setExecutor($executor);

        $this->assertBody(['data' => ['custom' => true]], self::postJson($client, ['documentId' => self::hash('Hello')]));
        $this->assertRejected(self::postJson($client, ['query' => '{ hello }']));
    }

    private static function countEntries(): int
    {
        /** @var ArrayAdapter $pool */
        $pool = static::getContainer()->get('app.graphql_document_cache');

        return count($pool->getValues());
    }

    private static function countCachedDocuments(): int
    {
        /** @var ArrayAdapter $pool */
        $pool = static::getContainer()->get('app.graphql_document_cache');

        return count(array_filter($pool->getValues(), static fn ($value): bool => is_array(unserialize((string) $value))));
    }
}
