<?php

namespace App\Http\Middleware;

use App\Authorization\RoadmapAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The gate in front of every roadmap route, the page and each write alike: anyone {@see RoadmapAccess::mayView()}
 * refuses gets a 403 before the controller runs. The controller and the audited Commands still check what each person
 * may write on top of this.
 */
class EnsureRoadmapAccess
{
    public function __construct(private readonly RoadmapAccess $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null && $this->access->mayView($user), 403, 'Only Admins, the roadmap editors and S6 HQ may open the roadmap.');

        return $next($request);
    }
}
