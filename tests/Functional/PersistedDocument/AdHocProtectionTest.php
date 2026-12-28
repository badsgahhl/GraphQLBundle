<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\Event\Events;
use Overblog\GraphQLBundle\Event\PersistedDocumentEvent;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

use function count;
use function str_repeat;

/**
 * The options that also protect a schema accepting the documents of clients.
 */
final class AdHocProtectionTest extends PersistedDocumentTestCase
{
    private const CUSTOM = 'persistedDocumentsCustom';

    #[DataProvider('describingRequests')]
    public function testNeutralErrors(array $params, string $original, string $sent): void
    {
        foreach (['allow', 'log', 'disabled'] as $mode) {
            $client = self::client($mode, self::CUSTOM);

            // off by default
            $this->assertStringContainsString($original, self::decodeError(self::postJson($client, $params)));

            /** @var ErrorListener $listener */
            $listener = static::getContainer()->get('app.error_listener');
            $count = count($listener->messages);
            $response = self::postJson($client, $params, '/graphql/neutral');
            $this->assertSame($sent, self::decodeError($response));
            $this->assertSame(200, $response->getStatusCode());
            $this->assertStringContainsString($original, $listener->messages[$count]);
        }
    }

    public static function describingRequests(): iterable
    {
        $document = 'The document is not valid.';
        $variables = 'The variables are not valid.';

        yield 'syntax' => [['query' => '{ hello'], 'Syntax Error', $document];
        yield 'unknown field' => [['query' => '{ helo }'], 'Did you mean "hello"?', $document];
        yield 'unknown argument' => [['query' => '{ items(firs: 1) { name } }'], 'Did you mean "first"?', $document];
        yield 'type of a literal' => [['query' => '{ items(first: "a") { name } }'], 'Int cannot represent non-integer value', $document];
        yield 'missing argument' => [['query' => '{ greeting }'], 'type "GreetingInput!" is required', $document];
        yield 'introspection' => [['query' => '{ __schema { types { name } } }'], 'introspection is not allowed', $document];
        yield 'variable' => [['query' => 'query ($i: GreetingInput!) { greeting(input: $i) }', 'variables' => ['i' => ['name' => 'a', 'internalNot' => 1]]], 'Did you mean "internalNote"?', $variables];
        yield 'null in a variable with a default value' => [['query' => 'query ($m: String = "a") { fail(message: $m) }', 'variables' => ['m' => null]], 'Argument "message" of non-null type "String!" must not be null.', $variables];

        // of the application
        yield 'resolver' => [['query' => '{ fail(message: "Out of stock.") }'], 'Out of stock.', 'Out of stock.'];
        yield 'scalar' => [['query' => 'query ($i: GreetingInput!) { greeting(input: $i) }', 'variables' => ['i' => ['name' => 'a', 'date' => 1]]], 'Dates are written YYYY-MM-DD.', 'Dates are written YYYY-MM-DD.'];
        yield 'complexity' => [['query' => '{ items { name } }'], 'Max query complexity should be 20 but got 50.', 'Max query complexity should be 20 but got 50.'];
    }

    public function testClientsOfApolloStillFallBack(): void
    {
        $response = self::postJson(self::client('allow', self::CUSTOM), self::apollo(str_repeat('a', 64)), '/graphql/neutral');
        $this->assertSame('PersistedQueryNotFound', self::decodeError($response));
        $this->assertSame(200, $response->getStatusCode());
    }

    public function testTokenLimit(): void
    {
        foreach (['allow', 'log', 'disabled', 'enforce'] as $mode) {
            $client = self::client($mode, self::CUSTOM);
            $reasons = [];
            /** @var EventDispatcherInterface $dispatcher */
            $dispatcher = static::getContainer()->get('event_dispatcher');
            $dispatcher->addListener(Events::PERSISTED_DOCUMENT_AD_HOC, static function (PersistedDocumentEvent $event) use (&$reasons): void {
                if ($event->isRejected()) {
                    $reasons[] = $event->getReason();
                }
            });

            $query = '{ '.str_repeat('hello ', 19).'}';
            $this->assertRejected(self::postJson($client, ['query' => $query], '/graphql/neutral'));
            // before the check of the operation, which parses the document
            $this->assertRejected(self::get($client, ['query' => 'mutation '.$query], '/graphql/neutral'));
            $this->assertSame('enforce' === $mode ? [null, null] : ['The document has too many tokens.', 'The document has too many tokens.'], $reasons);
            $this->assertStringContainsString('"message":"The request is not valid."', (string) self::postJson($client, [['query' => $query]], '/graphql/neutral/batch')->getContent());

            if ('enforce' !== $mode) {
                $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['query' => '{ '.str_repeat('hello ', 18).'}'], '/graphql/neutral'));
            }
            if ('disabled' !== $mode) {
                // registered, 25 tokens
                $this->assertBody(['data' => ['hello' => 'world']], self::postJson($client, ['documentId' => self::hash('First'), 'operationName' => 'First'], '/graphql/neutral'));
            }
        }
    }
}
