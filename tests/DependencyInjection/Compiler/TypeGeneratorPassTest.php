<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\DependencyInjection\Compiler;

use Overblog\GraphQLBundle\Definition\Builder\TypeFactory;
use Overblog\GraphQLBundle\DependencyInjection\Compiler\TypeGeneratorPass;
use Overblog\GraphQLBundle\DependencyInjection\Compiler\TypeTaggedServiceMappingPass;
use Overblog\GraphQLBundle\Executor\Executor;
use Overblog\GraphQLBundle\Generator\TypeGenerator;
use Overblog\GraphQLBundle\Generator\TypesConfigPacker;
use Overblog\GraphQLBundle\Resolver\TypeResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Reference;

use function array_keys;
use function sys_get_temp_dir;

final class TypeGeneratorPassTest extends TestCase
{
    private const PARAMETER = 'overblog_graphql_types.config';
    private const GENERATED_TYPES = ['Query' => 'App\\GraphQL\\QueryType', 'User' => 'App\\GraphQL\\UserType'];

    public function testGeneratedTypesAreHandedToTheResolverAsAMap(): void
    {
        $container = $this->createContainer();
        $container->setParameter(self::PARAMETER, self::typesConfig());
        $definitions = array_keys($container->getDefinitions());

        (new TypeGeneratorPass())->process($container);

        // not a single service is registered for the generated types
        $this->assertSame($definitions, array_keys($container->getDefinitions()));
        $this->assertSame([], $container->findTaggedServiceIds(TypeTaggedServiceMappingPass::TAG_NAME));

        $calls = $container->findDefinition('overblog_graphql.type_resolver')->getMethodCalls();
        $this->assertCount(1, $calls);
        [$method, $arguments] = $calls[0];
        $this->assertSame('setGeneratedTypes', $method);
        $this->assertInstanceOf(ServiceClosureArgument::class, $arguments[0]);
        $this->assertEquals([new Reference(TypeFactory::class)], $arguments[0]->getValues());
        $this->assertSame(self::GENERATED_TYPES, $arguments[1]);
    }

    public function testPackedConfigurationOfTheGeneratorIsUsedWithoutParameter(): void
    {
        $container = $this->createContainer();
        $container->getDefinition(TypeGenerator::class)->replaceArgument(0, TypesConfigPacker::pack(self::typesConfig()));

        (new TypeGeneratorPass())->process($container);

        [, $arguments] = $container->findDefinition('overblog_graphql.type_resolver')->getMethodCalls()[0];
        $this->assertSame(self::GENERATED_TYPES, $arguments[1]);
    }

    /**
     * Unless told otherwise, the document cache keeps what validation said about a document when no
     * field is hidden from some users only.
     */
    #[DataProvider('provideDocumentCacheValidation')]
    public function testDocumentCacheValidationIsDecidedFromTheTypes(?bool $configured, ?string $public, bool $packed, bool $expected): void
    {
        $container = $this->createContainer();
        $config = self::typesConfig();
        if (null !== $public) {
            $config['User']['config']['fields']['email'] = ['type' => 'String', 'public' => $public];
        }
        if ($packed) {
            $container->getDefinition(TypeGenerator::class)->replaceArgument(0, TypesConfigPacker::pack($config));
        } else {
            $container->setParameter(self::PARAMETER, $config);
        }
        // as the extension leaves it
        $container->setParameter('overblog_graphql.document_cache_validation', $configured);
        $container->register(Executor::class, Executor::class)
            ->setArguments(['pool', 'namespace', $configured ?? false, null, 16384]);

        (new TypeGeneratorPass())->process($container);

        $this->assertSame($expected, $container->getDefinition(Executor::class)->getArgument(2));
    }

    public static function provideDocumentCacheValidation(): iterable
    {
        foreach ([false, true] as $packed) {
            $suffix = $packed ? ', packed configuration' : '';

            yield 'nothing hidden'.$suffix => [null, null, $packed, true];
            yield 'field hidden by an expression'.$suffix => [null, '@=isGranted("ROLE_ADMIN")', $packed, false];
            // not an expression: the same for everybody
            yield 'field marked with a constant'.$suffix => [null, 'no', $packed, true];
            yield 'asked for, whatever the types'.$suffix => [true, '@=isGranted("ROLE_ADMIN")', $packed, true];
            yield 'refused'.$suffix => [false, null, $packed, false];
        }
    }

    public function testAnExecutorThatIsNotConfiguredForTheDocumentCacheIsLeftAlone(): void
    {
        foreach ([[], ['pool'], ['pool', 'namespace', 'custom']] as $arguments) {
            $container = $this->createContainer();
            $container->setParameter(self::PARAMETER, self::typesConfig());
            $container->setParameter('overblog_graphql.document_cache_validation', null);
            $container->register(Executor::class, Executor::class)->setArguments($arguments);

            (new TypeGeneratorPass())->process($container);

            $this->assertSame($arguments, $container->getDefinition(Executor::class)->getArguments());
        }

        // no document cache at all
        $container = $this->createContainer();
        $container->setParameter(self::PARAMETER, self::typesConfig());
        $container->register(Executor::class, Executor::class);
        (new TypeGeneratorPass())->process($container);
        $this->assertSame([], $container->getDefinition(Executor::class)->getArguments());
    }

    /**
     * By default, and without the parameter, the generated types are services as they always were, not shared:
     * a reset of the type resolver gives the next request new instances.
     */
    #[DataProvider('provideDefaultSettings')]
    public function testGeneratedTypesAreServicesByDefault(?bool $asServices): void
    {
        $container = $this->createContainer();
        $container->getParameterBag()->remove('overblog_graphql.generated_types_as_services');
        if (null !== $asServices) {
            $container->setParameter('overblog_graphql.generated_types_as_services', $asServices);
        }
        $container->setParameter(self::PARAMETER, self::typesConfig());

        (new TypeGeneratorPass())->process($container);

        $this->assertSame([], $container->findDefinition('overblog_graphql.type_resolver')->getMethodCalls());
        $tagged = $container->findTaggedServiceIds('overblog_graphql.type');
        $this->assertNotSame([], $tagged);
        foreach (array_keys($tagged) as $id) {
            $this->assertFalse($container->getDefinition($id)->isShared(), $id);
        }
    }

    public static function provideDefaultSettings(): iterable
    {
        yield 'no parameter' => [null];
        yield 'true' => [true];
    }

    public function testNothingIsRegisteredWithoutTypes(): void
    {
        $container = $this->createContainer();
        $container->setParameter(self::PARAMETER, []);

        (new TypeGeneratorPass())->process($container);

        $this->assertSame([], $container->findDefinition('overblog_graphql.type_resolver')->getMethodCalls());
    }

    public function testMissingConfigurationIsReported(): void
    {
        $this->expectException(ParameterNotFoundException::class);

        (new TypeGeneratorPass())->process($this->createContainer());
    }

    public function testGeneratedTypeWinsOverTaggedServiceWithTheSameAlias(): void
    {
        $container = $this->createContainer();
        $container->setParameter(self::PARAMETER, self::typesConfig());
        $container->register('app.user_type', stdClass::class)
            ->addTag(TypeTaggedServiceMappingPass::TAG_NAME, ['alias' => 'User'])
            ->addTag(TypeTaggedServiceMappingPass::TAG_NAME, ['alias' => 'LegacyUser']);
        $container->register('app.money_type', stdClass::class)
            ->addTag(TypeTaggedServiceMappingPass::TAG_NAME, ['alias' => 'Money']);

        (new TypeGeneratorPass())->process($container);
        (new TypeTaggedServiceMappingPass())->process($container);

        $calls = $container->findDefinition('overblog_graphql.type_resolver')->getMethodCalls();
        $this->assertSame(['setGeneratedTypes', 'setSolutionsLocator'], [$calls[0][0], $calls[1][0]]);

        [, $options, $aliases] = $calls[1][1];
        // the tagged services are all registered, but "User" stays the generated type
        $this->assertSame(['app.user_type', 'app.money_type'], array_keys($options));
        $this->assertSame(['User', 'LegacyUser'], $options['app.user_type']['aliases']);
        $this->assertSame(['LegacyUser' => 'app.user_type', 'Money' => 'app.money_type'], $aliases);
    }

    private function createContainer(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('overblog_graphql.class_namespace', 'App\\GraphQL');
        $container->setParameter('overblog_graphql.cache_dir', null);
        $container->setParameter('overblog_graphql.use_classloader_listener', true);
        $container->setParameter('overblog_graphql.cache_dir_permissions', null);
        $container->setParameter('kernel.cache_dir', sys_get_temp_dir().'/ogb-type-generator-pass');
        // the tests of this class are about the map of generated types, which is opt-in
        $container->setParameter('overblog_graphql.generated_types_as_services', false);
        $container->register(TypeResolver::class, TypeResolver::class);
        $container->setAlias('overblog_graphql.type_resolver', TypeResolver::class);
        $container->register(TypeGenerator::class, TypeGenerator::class)
            ->setArguments(['%'.self::PARAMETER.'%', 'builder', 'dispatcher', 'options']);

        return $container;
    }

    private static function typesConfig(): array
    {
        $config = [];
        foreach (['Query', 'User'] as $name) {
            $config[$name] = [
                'type' => 'object',
                'class_name' => $name.'Type',
                'inherits' => [],
                'decorator' => false,
                'config' => ['name' => $name, 'fields' => ['id' => ['type' => 'ID!']], 'interfaces' => [], 'builders' => []],
            ];
        }

        return $config;
    }
}
