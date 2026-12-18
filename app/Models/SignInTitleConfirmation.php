<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An Admin's word that a title that counts by name for sign-in is held by nobody on purpose, with why (18DEC26).
 * `title_key` is the title in lower case, as the title rule matches it; `title` is as the portal's list writes it.
 * Written only by `SignInTitleConfirmationRepository`, from the audited Commands under `Commands\SignIn`.
 */
#[Fillable(['title_key', 'title', 'reason', 'confirmed_by'])]
class SignInTitleConfirmation extends Model
{
    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** The key a title is stored under: trimmed, lower case. */
    public static function keyFor(string $title): string
    {
        return mb_strtolower(trim($title));
    }
}
