<?php

namespace App\Commands\Ics;

/** A leader of the section joins the conversation the portal started with a trooper (Epic 11). {@see JoinIcsConversationHandler}. */
final readonly class JoinIcsConversation
{
    public function __construct(
        public int $sectionId,
        public int $trooperId,
    ) {}
}
