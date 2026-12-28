<?php

declare(strict_types=1);

namespace Overblog\GraphQLBundle\Tests\Functional\PersistedDocument;

use Overblog\GraphQLBundle\Event\ErrorFormattingEvent;

final class ErrorListener
{
    /** @var list<string> */
    public array $messages = [];

    public function onErrorFormatting(ErrorFormattingEvent $event): void
    {
        $this->messages[] = $event->getFormattedError()['message'];
        $event->getFormattedError()['listener'] = true;
    }
}
