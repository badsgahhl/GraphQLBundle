<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument\Bypass;

use Overblog\GraphQLBundle\Definition\GraphQLServices;
use Overblog\GraphQLBundle\Generator\TypeGenerator;
use Symfony\Component\ExpressionLanguage\ExpressionLanguage;
use Symfony\Component\HttpFoundation\Request;

/**
 * Trusts the callers for which an expression is true, for instance hasRole('ROLE_API_TOOLS').
 */
final class ExpressionBypass implements PersistedDocumentBypassInterface
{
    private ExpressionLanguage $expressionLanguage;
    private GraphQLServices $services;
    private string $expression;

    public function __construct(ExpressionLanguage $expressionLanguage, GraphQLServices $services, string $expression)
    {
        $this->expressionLanguage = $expressionLanguage;
        $this->services = $services;
        $this->expression = $expression;
    }

    public function isTrusted(Request $request, string $schemaName): bool
    {
        // only true: an expression returning an object or a string is a mistake, not an approval
        return true === $this->expressionLanguage->evaluate($this->expression, [
            TypeGenerator::GRAPHQL_SERVICES => $this->services,
            'request' => $request,
            'schemaName' => $schemaName,
        ]);
    }
}
