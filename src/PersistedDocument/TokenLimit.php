<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\PersistedDocument;

use GraphQL\Error\SyntaxError;
use GraphQL\Language\Lexer;
use GraphQL\Language\Source;
use GraphQL\Language\Token;

use function substr_count;

/**
 * Counts the tokens of a document before anything parses it. The "maxTokens" option of the parser does not
 * exist in all the supported versions of graphql-php, and a document is parsed in several places.
 */
final class TokenLimit
{
    public static function isExceeded(string $document, int $maxTokens): bool
    {
        // The lexer goes through all the comments between two tokens at once. A "#" in a string counts as well.
        if (substr_count($document, '#') > $maxTokens) {
            return true;
        }

        $lexer = new Lexer(new Source($document));
        try {
            for ($i = 0; $i <= $maxTokens; ++$i) {
                if (Token::EOF === $lexer->advance()->kind) {
                    return false;
                }
            }
        } catch (SyntaxError $e) {
            // the parser stops at the same place
            return false;
        }

        return true;
    }
}
