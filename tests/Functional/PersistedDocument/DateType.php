<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use GraphQL\Error\UserError;
use GraphQL\Language\AST\Node;
use GraphQL\Type\Definition\ScalarType;

final class DateType extends ScalarType
{
    public string $name = 'Date';

    public function serialize($value): mixed
    {
        return $value;
    }

    public function parseValue($value): mixed
    {
        throw new UserError('Dates are written YYYY-MM-DD.');
    }

    public function parseLiteral(Node $valueNode, ?array $variables = null): mixed
    {
        return null;
    }
}
