<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Symfony\Component\HttpFoundation\Request;

final class TrustedCaller
{
    /**
     * @return mixed
     */
    public function __invoke(Request $request, string $schemaName)
    {
        return match ($request->headers->get('X-Caller')) {
            'trusted' => 'internal' === $schemaName,
            // not a boolean
            'mistake' => 'yes',
            default => false,
        };
    }
}
