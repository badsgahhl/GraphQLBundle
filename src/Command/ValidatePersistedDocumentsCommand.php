<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Command;

use GraphQL\Error\SyntaxError;
use GraphQL\Language\AST\FragmentDefinitionNode;
use GraphQL\Language\AST\OperationDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Type\Schema;
use GraphQL\Validator\DocumentValidator;
use Overblog\GraphQLBundle\Executor\Executor;
use Overblog\GraphQLBundle\PersistedDocument\Exception\InvalidManifestException;
use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentManifestInterface;
use Overblog\GraphQLBundle\Request\Executor as RequestExecutor;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function count;
use function is_string;
use function iterator_to_array;
use function sprintf;

final class ValidatePersistedDocumentsCommand extends Command
{
    private RequestExecutor $requestExecutor;

    /** @var iterable<string, PersistedDocumentManifestInterface> */
    private iterable $loaders;

    /**
     * @param iterable<string, PersistedDocumentManifestInterface> $loaders by schema name
     */
    public function __construct(RequestExecutor $requestExecutor, iterable $loaders)
    {
        parent::__construct();
        $this->requestExecutor = $requestExecutor;
        $this->loaders = $loaders;
    }

    protected function configure(): void
    {
        $this
            ->setName('graphql:persisted-documents:validate')
            ->setDescription('Validates the persisted documents against the schema they are registered for')
            ->addOption('schema', null, InputOption::VALUE_REQUIRED, 'Only validate the documents of this schema.')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $loaders = iterator_to_array($this->loaders);
        $schemaName = $input->getOption('schema');
        if (is_string($schemaName)) {
            if (!isset($loaders[$schemaName])) {
                $output->writeln(sprintf('<error>The schema "%s" has no persisted documents.</error>', OutputFormatter::escape($schemaName)));

                return 1;
            }
            $loaders = [$schemaName => $loaders[$schemaName]];
        }

        $valid = true;
        foreach ($loaders as $name => $loader) {
            $valid = $this->validate((string) $name, $loader, $output) && $valid;
        }

        return $valid ? 0 : 1;
    }

    private function validate(string $schemaName, PersistedDocumentManifestInterface $loader, OutputInterface $output): bool
    {
        try {
            $documents = $loader->getDocuments($schemaName);
        } catch (InvalidManifestException $e) {
            $output->writeln(sprintf('<error>%s: %s</error>', $schemaName, OutputFormatter::escape($e->getMessage())));

            return false;
        }

        if (null === $documents) {
            $output->writeln(sprintf('<comment>%s: not checked, the loader cannot list its documents.</comment>', $schemaName));

            return true;
        }

        $schema = $this->requestExecutor->getSchema($schemaName);
        $invalid = 0;
        foreach ($documents as $id => $document) {
            $errors = self::getErrors($schema, $document);
            if ([] === $errors) {
                continue;
            }

            ++$invalid;
            $output->writeln(sprintf('<error>%s: %s</error>', $schemaName, OutputFormatter::escape((string) $id)));
            foreach ($errors as $error) {
                $output->writeln('  - '.OutputFormatter::escape($error));
            }
        }

        $output->writeln(
            0 === $invalid
            ? sprintf('<info>%s: %d documents, no error</info>', $schemaName, count($documents))
            : sprintf('<comment>%s: %d documents, %d with errors</comment>', $schemaName, count($documents), $invalid)
        );

        return 0 === $invalid;
    }

    /**
     * @return list<string>
     */
    private static function getErrors(Schema $schema, string $document): array
    {
        try {
            $node = Parser::parse($document);
        } catch (SyntaxError $e) {
            return [$e->getMessage()];
        }

        $operations = 0;
        foreach ($node->definitions as $definition) {
            if ($definition instanceof OperationDefinitionNode) {
                ++$operations;
            } elseif (!$definition instanceof FragmentDefinitionNode) {
                return ['Only operations and fragments can be executed.'];
            }
        }
        if (0 === $operations) {
            return ['There is no operation.'];
        }

        $errors = [];
        foreach (DocumentValidator::validate($schema, $node, Executor::getSchemaRules()) as $error) {
            $errors[] = $error->getMessage();
        }

        return $errors;
    }
}
