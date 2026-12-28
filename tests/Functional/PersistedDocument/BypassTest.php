<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\PersistedDocumentEvent;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function str_repeat;

final class BypassTest extends PersistedDocumentTestCase
{
    private const TEST_CASE_BYPASS = 'persistedDocumentsBypass';
    private const AD_HOC = ['query' => '{ adHoc: hello }'];

    public function testExpression(): void
    {
        $client = self::client('enforce', self::TEST_CASE_BYPASS);
        $this->assertRejected(self::postJson($client, self::AD_HOC));
        $this->login($client, self::USER_RYAN);
        $this->assertRejected(self::postJson($client, self::AD_HOC));

        $client = self::client('enforce', self::TEST_CASE_BYPASS);
        $this->login($client, self::USER_ADMIN);
        $rejected = [];
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = static::getContainer()->get('event_dispatcher');
        $dispatcher->addListener(Events::PERSISTED_DOCUMENT_AD_HOC, static function (PersistedDocumentEvent $event) use (&$rejected): void {
            $rejected[] = $event->isRejected();
        });

        $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, self::AD_HOC));
        $this->assertBody([['id' => null, 'payload' => ['data' => ['adHoc' => 'world']]]], self::postJson($client, [self::AD_HOC], '/batch'));
        $this->assertSame([false, false], $rejected);
        $this->assertBody(['data' => ['mobile' => 'world']], self::postJson($client, ['documentId' => 'hello.v1']));
        // such a client falls back to the document
        $this->assertSame('PersistedQueryNotFound', self::decodeError(self::postJson($client, ['documentId' => 'unknown'])));
        // sees the schema
        $this->assertStringContainsString('internalNote', self::decodeError(self::postJson($client, ['documentId' => self::hash('Greeting'), 'variables' => ['input' => ['name' => 'a', 'internalNot' => 1]]])));
        // trusted for a schema, not for the others
        $this->assertSame(403, self::postJson($client, self::AD_HOC, '/graphql/internal')->getStatusCode());
    }

    public function testCallableAndCustomRejection(): void
    {
        $client = self::client('enforce', self::TEST_CASE_BYPASS);
        $rejection = ['errors' => [['message' => 'No.', 'extensions' => ['code' => 'FORBIDDEN']]]];
        $query = ['query' => '{ internalOnly }'];

        $this->assertBody($rejection, self::postJson($client, $query, '/graphql/internal'), 403);
        // this format is not accepted
        $this->assertBody($rejection, self::postJson($client, self::apollo(self::hash('Hello', 'internal')), '/graphql/internal'), 403);

        $client->setServerParameter('HTTP_X_CALLER', 'mistake');
        $this->assertBody($rejection, self::postJson($client, $query, '/graphql/internal'), 403);

        $client->setServerParameter('HTTP_X_CALLER', 'trusted');
        $this->assertBody(['data' => ['internalOnly' => 'internal']], self::postJson($client, $query, '/graphql/internal'));
        $this->assertRejected(self::postJson($client, self::AD_HOC));
    }

    public function testCustomLoaderAndFormatsNotAccepted(): void
    {
        $client = self::client('enforce', self::TEST_CASE_BYPASS);

        $this->assertBody(['data' => ['custom' => 'world']], self::postJson($client, ['documentId' => 'schema'], '/graphql/custom'));
        // the document is not the one that was hashed
        $this->assertSame('PersistedQueryNotFound', self::decodeError(self::postJson($client, ['documentId' => str_repeat('a', 64)], '/graphql/custom')));
        // clients of Apollo stop sending hashes
        $this->assertSame('PersistedQueryNotSupported', self::decodeError(self::postJson($client, self::apollo(self::hash('Hello')), '/graphql/custom')));
        $this->assertBody(['data' => ['adHoc' => 'world']], self::postJson($client, self::AD_HOC + self::apollo(self::hash('Hello')), '/graphql/custom'));
    }

    private function login(KernelBrowser $client, string $username): void
    {
        $client->setServerParameters(['PHP_AUTH_USER' => $username, 'PHP_AUTH_PW' => self::DEFAULT_PASSWORD]);
    }
}
