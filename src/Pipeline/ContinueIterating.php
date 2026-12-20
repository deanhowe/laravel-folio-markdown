<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Pipeline;

class ContinueIterating
{
    /**
     * Create a new continue iterating instance.
     */
    public function __construct(public State $state) {}
}
