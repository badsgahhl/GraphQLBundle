<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\Loader\PersistedDocumentLoaderInterface;

use function str_repeat;

final class CustomLoader implements PersistedDocumentLoaderInterface
{
    public function load(string $schemaName, string $id): ?string
    {
        return match ($id) {
            'schema' => '{ '.$schemaName.': hello }',
            // corrupted
            'sha256:'.str_repeat('a', 64) => '{ corrupted: hello }',
            default => null,
        };
    }
}
