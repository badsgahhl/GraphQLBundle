<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\DocumentReference;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

use function hash;
use function str_repeat;
use function strtoupper;

final class DocumentReferenceTest extends TestCase
{
    #[DataProvider('ids')]
    public function testFromId(string $id, ?string $expected): void
    {
        $this->assertSame($expected, DocumentReference::fromId($id)?->getId());
    }

    public static function ids(): iterable
    {
        $hash = hash('sha256', '{ hello }');

        yield 'hash' => [$hash, 'sha256:'.$hash];
        yield 'prefixed hash' => ['sha256:'.$hash, 'sha256:'.$hash];
        yield 'upper case hash' => [strtoupper($hash), 'sha256:'.$hash];
        yield 'opaque' => ['web/1.0:Hello', 'web/1.0:Hello'];
        yield 'opaque, case is kept' => ['Hello', 'Hello'];
        yield 'falsy' => ['0', '0'];
        yield 'sha1' => [hash('sha1', '{ hello }'), hash('sha1', '{ hello }')];
        yield 'longest' => [str_repeat('a', 255), str_repeat('a', 255)];
        yield 'too long' => [str_repeat('a', 256), null];
        yield 'empty' => ['', null];
        yield 'not a hash' => ['sha256:abc', null];
        yield 'line feed after a hash' => [$hash."\n", null];
        yield 'line feed after an ID' => ["hello\n", null];
        yield 'space' => ['a b', null];
        yield 'null byte' => ["a\0b", null];
        yield 'not ASCII' => ['é', null];
    }

    public function testIsHashOf(): void
    {
        $reference = DocumentReference::fromDocument('{ hello }');

        $this->assertTrue($reference->isHash());
        $this->assertTrue($reference->isHashOf('{ hello }'));
        $this->assertFalse($reference->isHashOf('{ hello }  '));
        $this->assertFalse(DocumentReference::fromId('hello')?->isHashOf('hello'));
    }
}
