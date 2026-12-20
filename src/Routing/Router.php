<?php

declare(strict_types=1);

namespace Moof\FolioMarkdown\Routing;

use Illuminate\Routing\Router as BaseRouter;

class Router extends BaseRouter
{
    /**
     * Determine if the route name exists, including Folio routes.
     */
    public function has($name): bool
    {
        // Check regular routes first
        if (parent::has($name)) {
            return true;
        }

        // Check Folio routes by attempting to generate the route
        try {
            $this->container->make('url')->route($name);

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
