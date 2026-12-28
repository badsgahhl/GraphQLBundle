<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\PersistedDocument;

use Overblog\GraphQLBundle\PersistedDocument\TokenLimit;
use PHPUnit\Framework\TestCase;

use function str_repeat;

final class TokenLimitTest extends TestCase
{
    public function testTokensAreCounted(): void
    {
        $this->assertFalse(TokenLimit::isExceeded('{ a b }', 4));
        $this->assertTrue(TokenLimit::isExceeded('{ a b }', 3));
        $this->assertFalse(TokenLimit::isExceeded('{ a(b: "c d e f g") }', 8));
        $this->assertFalse(TokenLimit::isExceeded('', 1));
        // for the parser
        $this->assertFalse(TokenLimit::isExceeded('{ a ? b c d e f }', 3));
    }

    public function testCommentsDoNotGoAroundTheLimit(): void
    {
        $this->assertFalse(TokenLimit::isExceeded("#a\n#b\n{ a }", 3));
        $this->assertTrue(TokenLimit::isExceeded(str_repeat("#\n", 100000).'{ a }', 1000));
    }
}
