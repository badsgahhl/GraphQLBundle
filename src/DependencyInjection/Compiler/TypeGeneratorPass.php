<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\DependencyInjection\Compiler;

use Exception;
use Overblog\GraphQLBundle\Definition\Builder\TypeFactory;
use Overblog\GraphQLBundle\Executor\Executor;
use Overblog\GraphQLBundle\ExpressionLanguage\ExpressionLanguage;
use Overblog\GraphQLBundle\Generator\Converter\ExpressionConverter;
use Overblog\GraphQLBundle\Generator\TypeBuilder;
use Overblog\GraphQLBundle\Generator\TypeGenerator;
use Overblog\GraphQLBundle\Generator\TypeGeneratorOptions;
use Overblog\GraphQLBundle\Generator\TypesConfigPacker;
use Symfony\Component\DependencyInjection\Argument\ServiceClosureArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\EventDispatcher\EventDispatcher;

use function array_key_exists;
use function is_array;
use function is_string;
use function preg_replace;
use function strrchr;
use function substr;

final class TypeGeneratorPass implements CompilerPassInterface
{
    private const TYPES_CONFIG_PARAMETER = 'overblog_graphql_types.config';
    private const AS_SERVICES_PARAMETER = 'overblog_graphql.generated_types_as_services';
    private const CACHE_VALIDATION_PARAMETER = 'overblog_graphql.document_cache_validation';

    /**
     * @throws Exception
     */
    public function process(ContainerBuilder $container): void
    {
        // We construct the TypeGenerator manually so that we don't have to boot the container
        // while we are in compilation phase.
        // See https://github.com/overblog/GraphQLBundle/issues/899
        $typesConfig = $this->getTypesConfig($container);
        $typeGenerator = new TypeGenerator(
            $typesConfig,
            new TypeBuilder(
                new ExpressionConverter(new ExpressionLanguage()),
                $container->getParameter('overblog_graphql.class_namespace')
            ),
            new EventDispatcher(),
            new TypeGeneratorOptions(
                $container->getParameter('overblog_graphql.class_namespace'),
                $container->getParameter('overblog_graphql.cache_dir'),
                $container->getParameter('overblog_graphql.use_classloader_listener'),
                $container->getParameter('kernel.cache_dir'),
                $container->getParameter('overblog_graphql.cache_dir_permissions'),
            )
        );

        /**
         * @var array<class-string, string> $generatedClasses
         *
         * @phpstan-ignore-next-line
         */
        $generatedClasses = $typeGenerator->compile(TypeGenerator::MODE_MAPPING_ONLY);

        // The generated types are services, as they always were, unless the application opts out
        // (generated_types_as_services: false). They are all created the same way by the type factory, and
        // one service definition per type is what makes the container slow to compile and big to load on
        // large schemas: opted out, the type resolver only gets a map alias => class.
        $generatedTypes = [];
        foreach ($generatedClasses as $class => $file) {
            $portion = strrchr($class, '\\');

            if (false !== $portion) {
                $portion = substr($portion, 1);
            } else {
                $portion = $class;
            }

            $generatedTypes[(string) preg_replace('/Type$/', '', $portion)] = $class;
        }

        if ([] !== $generatedTypes) {
            $typeResolver = $container->findDefinition('overblog_graphql.type_resolver');

            // without the parameter (a container not built by the extension): as services, as before
            $asServices = !$container->hasParameter(self::AS_SERVICES_PARAMETER) || (bool) $container->getParameter(self::AS_SERVICES_PARAMETER);

            if (!$asServices && TaggedServiceMappingPass::supportsCompiledSolutions($container, $typeResolver, TypeTaggedServiceMappingPass::GENERATED_TYPES_METHOD)) {
                $typeResolver->addMethodCall(
                    TypeTaggedServiceMappingPass::GENERATED_TYPES_METHOD,
                    [new ServiceClosureArgument(new Reference(TypeFactory::class)), $generatedTypes]
                );
            } else {
                // The default, or not the type resolver of the bundle (decorated or replaced), or one that
                // customizes how solutions are added: the generated types are tagged services, as they always were.
                foreach ($generatedTypes as $alias => $class) {
                    $container->register($class)
                        ->setFactory([new Reference(TypeFactory::class), 'create'])
                        ->setPublic(false)
                        ->setShared(false)
                        ->setArguments([$class])
                        ->addTag(TypeTaggedServiceMappingPass::TAG_NAME, ['alias' => $alias, 'generated' => true]);
                }
            }
        }

        $this->setDocumentCacheValidation($container, $typesConfig);
    }

    /**
     * The processed configuration of all types: the parameter, or the packed form the generator
     * service was given instead of it (see PackTypesConfigPass).
     *
     * @return array|string
     */
    private function getTypesConfig(ContainerBuilder $container)
    {
        if (!$container->hasParameter(self::TYPES_CONFIG_PARAMETER) && $container->hasDefinition(TypeGenerator::class)) {
            $packed = $container->getDefinition(TypeGenerator::class)->getArguments()[0] ?? null;

            if (TypesConfigPacker::isPacked($packed)) {
                return $packed;
            }
        }

        // @phpstan-ignore-next-line
        return $container->getParameter(self::TYPES_CONFIG_PARAMETER);
    }

    /**
     * Unless told what to do, the document cache only keeps what validation said about a document
     * when the answer is the same for everybody: a field hidden by a "public" expression exists for
     * some requests and not for other ones.
     *
     * @param array|string $typesConfig
     */
    private function setDocumentCacheValidation(ContainerBuilder $container, $typesConfig): void
    {
        if (!$container->hasParameter(self::CACHE_VALIDATION_PARAMETER)
            || null !== $container->getParameter(self::CACHE_VALIDATION_PARAMETER)
            || !$container->hasDefinition(Executor::class)
        ) {
            return;
        }

        $executorDefinition = $container->getDefinition(Executor::class);
        $arguments = $executorDefinition->getArguments();
        // only the definition the extension configured
        if (!array_key_exists(2, $arguments) || false !== $arguments[2]) {
            return;
        }

        foreach (is_string($typesConfig) ? TypesConfigPacker::unpackChunks($typesConfig) : [$typesConfig] as $types) {
            foreach ($types as $type) {
                foreach ($type['config']['fields'] ?? [] as $field) {
                    if (is_array($field) && isset($field['public']) && ExpressionLanguage::isStringWithTrigger($field['public'])) {
                        return;
                    }
                }
            }
        }

        $executorDefinition->replaceArgument(2, true);
    }
}
