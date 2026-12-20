<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown;

use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Moof\FolioMarkdown\Pipeline\CheckRouteConstraints;
use Moof\FolioMarkdown\Pipeline\ContinueIterating;
use Moof\FolioMarkdown\Pipeline\EnsureMatchesDomain;
use Moof\FolioMarkdown\Pipeline\EnsureNoDirectoryTraversal;
use Moof\FolioMarkdown\Pipeline\MatchDirectoryIndexViews;
use Moof\FolioMarkdown\Pipeline\MatchedView;
use Moof\FolioMarkdown\Pipeline\MatchLiteralDirectories;
use Moof\FolioMarkdown\Pipeline\MatchLiteralViews;
use Moof\FolioMarkdown\Pipeline\MatchRootIndex;
use Moof\FolioMarkdown\Pipeline\MatchWildcardDirectories;
use Moof\FolioMarkdown\Pipeline\MatchWildcardViews;
use Moof\FolioMarkdown\Pipeline\MatchWildcardViewsThatCaptureMultipleSegments;
use Moof\FolioMarkdown\Pipeline\SetMountPathOnMatchedView;
use Moof\FolioMarkdown\Pipeline\State;
use Moof\FolioMarkdown\Pipeline\StopIterating;
use Moof\FolioMarkdown\Pipeline\TransformModelBindings;
use Moof\FolioMarkdown\Routing\RouteConstraintManager;

class Router
{
    /**
     * The route constraint manager.
     */
    protected RouteConstraintManager $constraintManager;

    /**
     * Create a new router instance.
     *
     * @param  MountPath  $mountPath  The mount path to route within
     * @param  array<int, string>  $extensions  The file extensions to consider for routing
     * @param  RouteConstraintManager|null  $constraintManager  The constraint manager
     */
    public function __construct(
        protected MountPath $mountPath,
        protected array $extensions = ['.blade.php', '.blade.md', '.md'],
        ?RouteConstraintManager $constraintManager = null
    ) {
        $this->constraintManager = $constraintManager ?? new RouteConstraintManager;
    }

    /**
     * Get the route constraint manager.
     *
     * @return RouteConstraintManager The constraint manager
     */
    public function constraints(): RouteConstraintManager
    {
        return $this->constraintManager;
    }

    /**
     * Match the given URI to a view via page-based routing.
     *
     * @param  Request  $request  The HTTP request
     * @param  string  $uri  The URI to match
     * @return MatchedView|null The matched view, or null if no match was found
     */
    public function match(Request $request, string $uri): ?MatchedView
    {
        $uri = strlen($uri) > 1 ? trim($uri, '/') : $uri;

        if ($view = $this->matchAtPath($request, $uri)) {
            return $view;
        }

        return null;
    }

    /**
     * Resolve the given URI via page-based routing at the given mount path.
     *
     * @param  Request  $request  The HTTP request
     * @param  string  $uri  The URI to match
     * @return MatchedView|null The matched view, or null if no match was found
     */
    protected function matchAtPath(Request $request, string $uri): ?MatchedView
    {
        $state = new State(
            uri: $uri,
            mountPath: $this->mountPath->path,
            segments: explode('/', $uri)
        );

        for ($i = 0; $i < $state->uriSegmentCount(); $i++) {
            $value = (new Pipeline)
                ->send($state->forIteration($i))
                ->through([
                    new EnsureMatchesDomain($request, $this->mountPath),
                    new EnsureNoDirectoryTraversal,
                    new TransformModelBindings($request, $this->extensions),
                    new SetMountPathOnMatchedView,
                    new MatchRootIndex($this->extensions),
                    new MatchDirectoryIndexViews($this->extensions),
                    new MatchWildcardViewsThatCaptureMultipleSegments($this->extensions),
                    new MatchLiteralDirectories,
                    new MatchWildcardDirectories,
                    new MatchLiteralViews($this->extensions),
                    new MatchWildcardViews($this->extensions),
                    new CheckRouteConstraints($this->constraintManager),
                ])->then(fn () => new StopIterating);

            if ($value instanceof MatchedView) {
                return $value;
            } elseif ($value instanceof ContinueIterating) {
                $state = $value->state;

                continue;
            } elseif ($value instanceof StopIterating) {
                break;
            }
        }

        return null;
    }
}
