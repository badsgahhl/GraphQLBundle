<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\DependencyInjection;

use Overblog\GraphQLBundle\CacheWarmer\PersistedDocumentsCacheWarmer;
use Overblog\GraphQLBundle\Command\ValidatePersistedDocumentsCommand;
use Overblog\GraphQLBundle\Controller\GraphController;
use Overblog\GraphQLBundle\DependencyInjection\OverblogGraphQLExtension;
use Overblog\GraphQLBundle\Executor\Executor;
use Overblog\GraphQLBundle\PersistedDocument\RegisteredDocuments;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function array_keys;
use function sys_get_temp_dir;

final class PersistedDocumentsTest extends TestCase
{
    public function testNothingIsRegisteredByDefault(): void
    {
        $container = $this->load(null);

        foreach ([RegisteredDocuments::class, PersistedDocumentsCacheWarmer::class, ValidatePersistedDocumentsCommand::class] as $id) {
            $this->assertFalse($container->hasDefinition($id));
        }
        $this->assertCount(5, $container->getDefinition(GraphController::class)->getArguments());
        $this->assertSame([], $container->getDefinition(Executor::class)->getArguments());
        /** @var array $config */
        $config = $container->getParameter('overblog_graphql.config');
        $this->assertSame(['query', 'mutation', 'subscription', 'resettable', 'types'], array_keys($config['definitions']['schema']['default']));
    }

    #[DataProvider('validConfigurations')]
    public function testValidConfiguration(array $config): void
    {
        $container = $this->load($config);

        $this->assertTrue($container->hasDefinition('overblog_graphql.persisted_documents.policy.default'));
        $this->assertArrayHasKey('$persistedDocumentPolicies', $container->getDefinition(GraphController::class)->getArguments());
    }

    public static function validConfigurations(): iterable
    {
        yield 'loader' => [['loader' => 'app.loader', 'mode' => 'enforce']];
        yield 'disabled by default' => [['loader' => 'app.loader']];
        yield 'resolver' => [['loader' => 'app.loader', 'mode_resolver' => 'app.resolver']];
        yield 'one manifest' => [['manifests' => 'a.json', 'mode' => 'log']];
        yield 'manifests' => [['manifests' => ['a.json', 'b.json'], 'mode' => 'allow']];
    }

    #[DataProvider('invalidConfigurations')]
    public function testInvalidConfigurationIsReported(array $config, string $message): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage($message);
        $this->load($config);
    }

    public static function invalidConfigurations(): iterable
    {
        $unknownMode = static fn (string $mode): string => 'Unknown mode '.$mode.' for the persisted documents of the schema "default", expected one of: disabled, allow, log, enforce.';

        yield 'unknown mode' => [['loader' => 'app.loader', 'mode' => 'enforced'], $unknownMode('"enforced"')];
        yield 'case' => [['loader' => 'app.loader', 'mode' => 'Enforce'], $unknownMode('"Enforce"')];
        yield 'empty mode' => [['loader' => 'app.loader', 'mode' => ''], $unknownMode('""')];
        yield 'null mode' => [['loader' => 'app.loader', 'mode' => null], $unknownMode('null')];
        yield 'boolean mode' => [['loader' => 'app.loader', 'mode' => true], $unknownMode('true')];
        yield 'no loader' => [['mode' => 'enforce'], 'Persisted documents need either a "loader" or "manifests"'];
        yield 'loader and manifests' => [['loader' => 'app.loader', 'manifests' => ['a.json']], 'Persisted documents need either a "loader" or "manifests"'];
        yield 'mode and resolver' => [['loader' => 'app.loader', 'mode' => 'enforce', 'mode_resolver' => 'app.resolver'], 'either a "mode" or given by a "mode_resolver"'];
        yield 'neutral errors' => [['loader' => 'app.loader', 'neutral_errors' => 'yes'], 'must be true, false or null'];
        yield 'tokens' => [['loader' => 'app.loader', 'max_ad_hoc_tokens' => 0], 'must be greater than 0 or null'];
        yield 'status code' => [['loader' => 'app.loader', 'rejection' => ['status_code' => 42]], 'status_code'];
    }

    private function load(?array $persistedDocuments): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.cache_dir', sys_get_temp_dir());
        $schema = ['query' => 'Query'] + (null === $persistedDocuments ? [] : ['persisted_documents' => $persistedDocuments]);
        (new OverblogGraphQLExtension())->load([['definitions' => ['schema' => ['default' => $schema]]]], $container);

        return $container;
    }
}
