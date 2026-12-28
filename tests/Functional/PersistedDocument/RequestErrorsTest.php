<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The document cannot be chosen when the mode is "enforce", the variables can: errors must not describe the schema.
 */
final class RequestErrorsTest extends PersistedDocumentTestCase
{
    #[DataProvider('invalidVariables')]
    public function testInvalidVariablesSayNothingAboutTheSchema(array $variables, string $original, string $sent = 'The variables are not valid.'): void
    {
        $params = ['documentId' => self::hash('Greeting'), 'variables' => $variables];

        $client = self::client('allow', 'persistedDocumentsBypass');
        $this->assertStringContainsString($original, self::decodeError(self::postJson($client, $params)));

        $client = self::client('enforce', 'persistedDocumentsBypass');
        $response = self::postJson($client, $params);
        $this->assertStringContainsString($sent, self::decodeError($response));
        if ('The variables are not valid.' === $sent) {
            $this->assertStringNotContainsString('internal', strtolower((string) $response->getContent()));
            $this->assertStringNotContainsString('GreetingInput', (string) $response->getContent());
        }

        // the listeners, among them the one writing to the log, are given the original error
        /** @var ErrorListener $listener */
        $listener = static::getContainer()->get('app.error_listener');
        $this->assertStringContainsString($original, $listener->messages[0]);
        $this->assertStringContainsString('"listener":true', (string) $response->getContent());

        // batches too
        $response = self::postJson($client, [$params], '/batch');
        $this->assertStringContainsString($sent, (string) $response->getContent());
    }

    public static function invalidVariables(): iterable
    {
        yield 'unknown field' => [['input' => ['name' => 'a', 'internalNot' => 'b']], 'Did you mean "internalNote"?'];
        yield 'missing field' => [['input' => ['internalNote' => 'b']], 'Field "name" of required type "String!" was not provided.'];
        yield 'enum' => [['input' => ['name' => 'a', 'color' => 'INTERNAL_RE']], 'INTERNAL_RED'];
        yield 'no variable' => [[], 'of required type "GreetingInput!" was not provided.'];
        yield 'not an object' => [['input' => 'a'], 'Expected type "GreetingInput" to be an object.'];
        // written by the application for the client
        yield 'scalar of the application' => [['input' => ['name' => 'a', 'date' => 'x']], 'Dates are written YYYY-MM-DD.', 'Dates are written YYYY-MM-DD.'];
    }

    public function testOtherErrorsAreNotHidden(): void
    {
        $client = self::client('enforce');

        // of the application
        $this->assertSame('Out of stock.', self::decodeError(self::postJson($client, ['documentId' => self::hash('Fail'), 'variables' => ['message' => 'Out of stock.']])));
        // name of the operation
        $this->assertStringContainsString('Unknown operation named "Nope"', self::decodeError(self::postJson($client, ['documentId' => self::hash('First'), 'operationName' => 'Nope'])));
        $this->assertStringContainsString('Must provide operation name', self::decodeError(self::postJson($client, ['documentId' => self::hash('First')])));
    }

    public function testRegisteredDocumentThatIsNotValidAnymore(): void
    {
        $params = ['documentId' => self::hash('Outdated')];

        $this->assertStringContainsString('Did you mean "hello"?', self::decodeError(self::postJson(self::client('allow'), $params)));
        $this->assertSame('The document is not valid.', self::decodeError(self::postJson(self::client('enforce'), $params)));
    }

    /**
     * Being registered does not make a document trustworthy.
     */
    public function testLimitsAndAccessStillApply(): void
    {
        $client = self::client('enforce');

        // more than once: the document is cached
        for ($i = 0; $i < 3; ++$i) {
            $this->assertSame('Max query depth should be 3 but got 4.', self::decodeError(self::postJson($client, ['documentId' => self::hash('TooDeep')])));
            $this->assertBody(['data' => ['items' => [['name' => 'one']]]], self::postJson($client, ['documentId' => self::hash('Items'), 'variables' => ['first' => 2]]));
            $this->assertSame('Max query complexity should be 20 but got 50.', self::decodeError(self::postJson($client, ['documentId' => self::hash('Items')])));
            $this->assertSame('Max query complexity should be 20 but got 100.', self::decodeError(self::postJson($client, ['documentId' => self::hash('Items'), 'variables' => ['first' => 100]])));
        }

        foreach ([[self::USER_RYAN, null], [self::USER_ADMIN, 'treasure'], [self::USER_RYAN, null]] as [$user, $secret]) {
            $client->setServerParameters(['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => self::DEFAULT_PASSWORD]);
            $this->assertStringContainsString('"data":'.json_encode(['secret' => $secret]), (string) self::postJson($client, ['documentId' => self::hash('Secret')])->getContent());
        }
    }
}
