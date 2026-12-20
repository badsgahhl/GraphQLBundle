<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Resolver;

use GraphQL\Type\Definition\ResolveInfo;
use Overblog\GraphQLBundle\Resolver\FieldResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ResolverFieldTest extends TestCase
{
    /**
     * @param mixed            $source
     * @param bool|string|null $expected
     */
    #[DataProvider('resolverProvider')]
    public function testDefaultFieldResolveFn(string $fieldName, $source, $expected): void
    {
        $info = $this->getMockBuilder(ResolveInfo::class)->disableOriginalConstructor()->getMock();
        $info->fieldName = $fieldName;

        $this->assertSame($expected, (new FieldResolver())($source, [], [], $info));
    }

    /**
     * How a value is read is remembered per class and field: classes sharing a field name do not mix up.
     */
    public function testValuesOfDifferentClassesAreReadTheirOwnWay(): void
    {
        $withGetter = new class() {
            public string $title = 'property';

            public function getTitle(): string
            {
                return 'getter';
            }
        };
        $withIsser = new class() {
            public function isTitle(): string
            {
                return 'isser';
            }
        };
        $withProperty = new class() {
            public string $title = 'property';

            // never called: that is what the test is about
            // @phpstan-ignore-next-line
            private function getTitle(): string
            {
                return 'private getter';
            }
        };
        $withMagicCall = new class() {
            public function __call(string $method, array $arguments): string
            {
                return 'magic '.$method;
            }
        };
        $withMagicGet = new class() {
            public function __isset(string $name): bool
            {
                return 'title' === $name;
            }

            public function __get(string $name): string
            {
                return 'magic property';
            }
        };
        $withNothing = new stdClass();
        $late = new stdClass();

        for ($i = 0; $i < 3; ++$i) {
            $this->assertSame('getter', FieldResolver::valueFromObjectOrArray($withGetter, 'title'));
            $this->assertSame('isser', FieldResolver::valueFromObjectOrArray($withIsser, 'title'));
            $this->assertSame('property', FieldResolver::valueFromObjectOrArray($withProperty, 'title'));
            $this->assertSame('magic gettitle', FieldResolver::valueFromObjectOrArray($withMagicCall, 'title'));
            $this->assertSame('magic property', FieldResolver::valueFromObjectOrArray($withMagicGet, 'title'));
            $this->assertNull(FieldResolver::valueFromObjectOrArray($withMagicGet, 'other'));
            $this->assertNull(FieldResolver::valueFromObjectOrArray($withNothing, 'title'));
            $this->assertSame('array', FieldResolver::valueFromObjectOrArray(['title' => 'array'], 'title'));
            // the same field written with an underscore is another field of the same class
            $this->assertSame('getter', FieldResolver::valueFromObjectOrArray($withGetter, 'ti_tle'));
            $this->assertNull(FieldResolver::valueFromObjectOrArray($withProperty, 'ti_tle'));

            // a property added to an object of a class already seen without it
            $this->assertSame(0 === $i ? null : 'dynamic', FieldResolver::valueFromObjectOrArray($late, 'title'));
            $late->title = 'dynamic';
        }
    }

    public static function resolverProvider(): array
    {
        $object = new Toto();

        return [
            ['key', ['key' => 'toto'], 'toto'],
            ['fake', ['coco'], null],
            ['privatePropertyWithoutGetter', $object, null],
            ['privatePropertyWithoutGetterUsingCallBack', $object, Toto::PRIVATE_PROPERTY_WITHOUT_GETTER],
            ['privatePropertyWithGetter', $object, Toto::PRIVATE_PROPERTY_WITH_GETTER_VALUE],
            ['private_property_with_getter2', $object, Toto::PRIVATE_PROPERTY_WITH_GETTER2_VALUE],
            ['not_object_or_array', 'String', null],
            ['name', $object, $object->name],
            ['enabled', $object, $object->isEnabled()],
            ['isDisabled', $object, $object->isDisabled()],
        ];
    }
}
