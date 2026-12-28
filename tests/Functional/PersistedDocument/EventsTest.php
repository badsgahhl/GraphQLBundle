<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\PersistedDocumentEvent;
use Overblog\GraphQLBundle\EventListener\AdHocDocumentLoggerListener;
use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentMode;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;

use function array_map;
use function hash;
use function json_encode;
use function str_repeat;

final class EventsTest extends PersistedDocumentTestCase
{
    private const AD_HOC = '{ adHoc: hello }';

    /** @var list<array{0: string, 1: PersistedDocumentEvent}> */
    private array $events = [];

    public function testResolved(): void
    {
        $client = $this->listen('enforce');
        $client->setServerParameters(['HTTP_APOLLOGRAPHQL_CLIENT_NAME' => 'web', 'HTTP_GRAPHQL_CLIENT_VERSION' => '1.2']);
        self::postJson($client, ['documentId' => self::hash('First'), 'operationName' => 'First']);

        $this->assertCount(1, $this->events);
        [$name, $event] = $this->events[0];
        $this->assertSame(Events::PERSISTED_DOCUMENT_RESOLVED, $name);
        $this->assertSame('default', $event->getSchemaName());
        $this->assertSame(PersistedDocumentMode::Enforce, $event->getMode());
        $this->assertSame('sha256:'.self::hash('First'), $event->getId());
        $this->assertSame('First', $event->getOperationName());
        $this->assertSame('web', $event->getClientName());
        $this->assertSame('1.2', $event->getClientVersion());
        $this->assertFalse($event->isRejected());
        $this->assertNull($event->getReason());
        $this->assertSame($client->getRequest(), $event->getRequest());
    }

    public function testNotFoundAndAdHocWhenRejected(): void
    {
        $client = $this->listen('enforce');
        self::postJson($client, [
            ['documentId' => 'unknown'],
            ['documentId' => 'hello.v1', 'query' => self::AD_HOC],
            ['documentId' => ['a']],
            ['query' => self::AD_HOC],
            ['operationName' => ['a']],
        ], '/graphql/internal/batch');

        $adHocId = 'sha256:'.hash('sha256', self::AD_HOC);
        $this->assertSame([
            [Events::PERSISTED_DOCUMENT_NOT_FOUND, 'unknown', true, 'PersistedQueryNotFound'],
            [Events::PERSISTED_DOCUMENT_NOT_FOUND, 'hello.v1', true, 'The ID is not the hash of the document.'],
            [Events::PERSISTED_DOCUMENT_NOT_FOUND, null, true, 'The ID of the document is not valid.'],
            [Events::PERSISTED_DOCUMENT_AD_HOC, $adHocId, true, null],
            [Events::PERSISTED_DOCUMENT_AD_HOC, null, true, null],
        ], $this->summary());
        $this->assertSame('internal', $this->events[0][1]->getSchemaName());
    }

    public function testAdHocDocumentsAreOnlyReportedInLogMode(): void
    {
        $client = $this->listen('allow');
        self::postJson($client, ['query' => self::AD_HOC]);
        $this->assertSame([], $this->summary());

        $client = $this->listen('log');
        self::postJson($client, ['query' => self::AD_HOC]);
        // the hash is not registered
        self::postJson($client, self::apollo(hash('sha256', self::AD_HOC)) + ['query' => self::AD_HOC]);
        $adHoc = [Events::PERSISTED_DOCUMENT_AD_HOC, 'sha256:'.hash('sha256', self::AD_HOC), false, null];
        $this->assertSame([$adHoc, $adHoc], $this->summary());

        $client = $this->listen('disabled');
        self::postJson($client, ['query' => self::AD_HOC, 'documentId' => 'unknown']);
        $this->assertSame([], $this->summary());
    }

    public function testHeadersOfTheClientAreConfigurable(): void
    {
        $client = $this->listen('enforce', 'persistedDocumentsCustom');
        $client->setServerParameters(['HTTP_X_APP' => str_repeat('a', 5000), 'HTTP_X_BUILD' => '42', 'HTTP_APOLLOGRAPHQL_CLIENT_NAME' => 'web']);
        self::postJson($client, ['documentId' => 'schema'], '/graphql/custom');

        $this->assertSame(str_repeat('a', 255), $this->events[0][1]->getClientName());
        $this->assertSame('42', $this->events[0][1]->getClientVersion());
    }

    public function testNothingTheClientChoseIsWrittenToTheLogUnchecked(): void
    {
        $records = [];
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('notice')->willReturnCallback(static function (string $message, array $context) use (&$records): void {
            $records[] = [$message, $context];
        });
        $listener = new AdHocDocumentLoggerListener($logger);
        $request = new Request([], ['query' => '{ user(email: "jane@example.com") }', 'variables' => ['a' => 'private']]);

        $event = static fn (PersistedDocumentMode $mode, ?string $operationName): PersistedDocumentEvent => new PersistedDocumentEvent($request, 'default', $mode, 'sha256:abc', $operationName, false, null, '@scope/web app', "1\n[error] forged");
        $listener->onAdHocDocument($event(PersistedDocumentMode::Log, 'Hello'));
        $listener->onAdHocDocument($event(PersistedDocumentMode::Log, 'jane@example.com'));
        $listener->onAdHocDocument($event(PersistedDocumentMode::Enforce, 'Hello'));
        $listener->onDocumentNotFound($event(PersistedDocumentMode::Allow, 'Hello'));
        $listener->onDocumentNotFound($event(PersistedDocumentMode::Log, 'Hello'));

        $context = ['schema' => 'default', 'id' => 'sha256:abc', 'reason' => null, 'operation' => 'Hello', 'client' => '@scope/web app', 'client_version' => '(invalid)'];
        $message = 'A GraphQL document that is not persisted was executed.';
        $this->assertEquals([
            [$message, $context],
            [$message, ['operation' => '(invalid)'] + $context],
            ['The ID of a persisted GraphQL document does not lead to a document.', $context],
        ], $records);
        $this->assertStringNotContainsString('private', (string) json_encode($records));
    }

    private function listen(string $mode, string $testCase = self::TEST_CASE): KernelBrowser
    {
        $client = self::client($mode, $testCase);
        $this->events = [];
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get('event_dispatcher');
        foreach ([Events::PERSISTED_DOCUMENT_RESOLVED, Events::PERSISTED_DOCUMENT_NOT_FOUND, Events::PERSISTED_DOCUMENT_AD_HOC] as $name) {
            $dispatcher->addListener($name, function (PersistedDocumentEvent $event) use ($name): void {
                $this->events[] = [$name, $event];
            });
        }

        return $client;
    }

    private function summary(): array
    {
        return array_map(
            static fn (array $event): array => [$event[0], $event[1]->getId(), $event[1]->isRejected(), $event[1]->getReason()],
            $this->events
        );
    }
}
