<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentMode;
use Overblog\GraphQLBundle\PersistedDocument\PersistedDocumentModeResolverInterface;
use Symfony\Component\HttpFoundation\Request;

use function in_array;

/**
 * The example of the documentation.
 */
final class HostModeResolver implements PersistedDocumentModeResolverInterface
{
    private const OPEN_HOSTS = ['apps.example.com'];

    public function resolveMode(Request $request, string $schemaName): PersistedDocumentMode
    {
        return in_array($request->getHost(), self::OPEN_HOSTS, true) ? PersistedDocumentMode::Log : PersistedDocumentMode::Enforce;
    }
}
