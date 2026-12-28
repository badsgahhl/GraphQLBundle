<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use Symfony\Component\HttpFoundation\Request;

interface PersistedDocumentModeResolverInterface
{
    /**
     * The mode of all the operations of an HTTP request, also of a batch.
     *
     * It is called once, after the authentication of the user. If it fails, the mode is "enforce".
     */
    public function resolveMode(Request $request, string $schemaName): PersistedDocumentMode;
}
