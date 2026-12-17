<?php

namespace App\Commands\Fireteams;

use App\Models\FireteamOrder;

/**
 * A company's command sets its fireteam policy over every section beneath it: `$show` shows or hides FTLs on every
 * section's post, `$order` LeadersFirst keeps every section on "all FTLs above the rest", and a null leaves that
 * choice to the sections. `$slAslLead` lets the sections' SL and ASL lead a fireteam as well (off by default).
 * `$flights` makes every section group by flights (true) or fireteams (false), or leaves it to them (null); it is
 * changed only when `$setFlights` is true, so a caller that does not know about flights leaves it as it was. The rest of
 * the policy is given each time. Handled by {@see SetCompanyFireteamPolicyHandler}.
 */
final readonly class SetCompanyFireteamPolicy
{
    public function __construct(
        public int $companyId,
        public ?bool $show,
        public ?FireteamOrder $order,
        public bool $slAslLead = false,
        public ?bool $flights = null,
        public bool $setFlights = false,
    ) {}
}
