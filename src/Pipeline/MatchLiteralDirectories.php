<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Pipeline;

use Closure;

class MatchLiteralDirectories
{
    /**
     * Invoke the routing pipeline handler.
     */
    public function __invoke(State $state, Closure $next): mixed
    {
        return ! $state->onLastUriSegment() && $state->currentUriSegmentIsDirectory()
                    ? new ContinueIterating($state)
                    : $next($state);
    }
}
