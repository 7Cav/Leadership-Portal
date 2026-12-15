<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A leader's Undo of an automatic link (#1002): the automatic link (nightly or Find missing IDs) never pairs this trooper with this ID on this game
 * again, though a leader still can by hand. Portal-owned (AD-22), written only through
 * `GameIdentityRejectionRepository` by the audited Undo Command.
 */
#[Fillable(['trooper_id', 'game_id', 'platform_id', 'rejected_by'])]
class GameIdentityRejection extends Model {}
