<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentMode;
use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentModeResolverInterface;
use RuntimeException;
use Symfony\Component\HttpFoundation\Request;

final class HeaderModeResolver implements PersistedDocumentModeResolverInterface
{
    public int $calls = 0;

    public function resolveMode(Request $request, string $schemaName): PersistedDocumentMode
    {
        ++$this->calls;
        $mode = $request->headers->get('X-Mode');

        // not what the interface asks for
        if ('null' === $mode || 'string' === $mode) {
            // @phpstan-ignore-next-line
            return 'null' === $mode ? null : 'allow';
        }

        if ('exception' === $mode) {
            throw new RuntimeException('Out of order.');
        }

        return PersistedDocumentMode::from((string) $mode);
    }
}
