<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Events;

use Moof\FolioMarkdown\MountPath;
use Moof\FolioMarkdown\Pipeline\MatchedView;

class ViewMatched
{
    /**
     * Create a new view matched event instance.
     */
    public function __construct(
        public MatchedView $matchedView,
        public MountPath $mountPath,
    ) {}
}
