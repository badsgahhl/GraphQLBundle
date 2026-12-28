<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\Command;

use Overblog\GraphQLBundle\Command\ValidatePersistedDocumentsCommand;
use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use Overblog\GraphQLBundle\Tests\Functional\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Tester\CommandTester;

use function hash;
use function preg_replace;

final class ValidatePersistedDocumentsCommandTest extends TestCase
{
    public function testDocumentsAreValidatedAgainstTheirSchema(): void
    {
        $tester = $this->tester('persistedDocumentsBypass');

        $this->assertSame(0, $tester->execute(['--schema' => 'internal']));
        $this->assertStringContainsString('internal: 3 documents, no error', $tester->getDisplay());

        $this->assertSame(1, $tester->execute([]));
        $display = $tester->getDisplay();
        $this->assertStringContainsString('default: sha256:'.hash('sha256', 'query Outdated { helo }')."\n".'  - Cannot query field "helo" on type "Query". Did you mean "hello"?', $display);
        $this->assertStringContainsString('  - Max query depth should be 3 but got 4.', $display);
        $this->assertStringContainsString('default: 14 documents, 2 with errors', $display);
        $this->assertStringContainsString('internal: 3 documents, no error', $display);
        $this->assertStringContainsString('custom: not checked, the loader cannot list its documents.', $display);
    }

    public function testInvalidManifests(): void
    {
        $tester = $this->tester('persistedDocumentsInvalid');

        $this->assertSame(1, $tester->execute(['--schema' => 'internal']));
        $this->assertStringContainsString('is not the hash of its document.', (string) preg_replace('/\s+/', ' ', $tester->getDisplay()));

        $this->assertSame(1, $tester->execute(['--schema' => 'types']));
        $display = $tester->getDisplay();
        $this->assertStringContainsString("types: type\n  - Only operations and fragments can be executed.", $display);
        $this->assertStringContainsString("types: fragment\n  - There is no operation.", $display);
        $this->assertStringContainsString("types: syntax\n  - Syntax Error", $display);
        $this->assertStringContainsString("types: introspection\n  - GraphQL introspection is not allowed", $display);
        $this->assertStringContainsString('types: 5 documents, 4 with errors', $display);
    }

    public function testUnknownSchema(): void
    {
        $tester = $this->tester('persistedDocuments');

        $this->assertSame(1, $tester->execute(['--schema' => 'open']));
        $this->assertStringContainsString('The schema "open" has no persisted documents.', $tester->getDisplay());
    }

    public function testInvalidManifestMakesTheWarmUpFail(): void
    {
        static::bootKernel(['test_case' => 'persistedDocumentsInvalid']);
        /** @phpstan-ignore-next-line */
        $application = new Application(static::$kernel);
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);

        $this->expectException(InvalidManifestException::class);
        $application->run(new ArrayInput(['command' => 'cache:warmup']), new NullOutput());
    }

    private function tester(string $testCase): CommandTester
    {
        static::bootKernel(['test_case' => $testCase]);
        /** @var ValidatePersistedDocumentsCommand $command */
        $command = static::getContainer()->get(ValidatePersistedDocumentsCommand::class);

        return new CommandTester($command);
    }
}
