<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Pipeline;

use Closure;
use Illuminate\Support\Str;
use Moof\FolioMarkdown\Exceptions\PossibleDirectoryTraversal;

class EnsureNoDirectoryTraversal
{
    /**
     * Invoke the routing pipeline handler.
     *
     * @throws PossibleDirectoryTraversal
     */
    public function __invoke(State $state, Closure $next): mixed
    {
        if (! ($view = $next($state)) instanceof MatchedView) {

            if (Str::of($state->uri)->startsWith('..')) {
                throw new PossibleDirectoryTraversal;
            }

            return $view;
        }

        if (! Str::of(realpath($view->path))->startsWith($state->mountPath.DIRECTORY_SEPARATOR)) {
            throw new PossibleDirectoryTraversal;
        }

        return $view;
    }
}
