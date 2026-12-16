<?php

namespace App\Integration\Cavbot\Data;

/**
 * What cavbot2 did with one send: the recipients it messaged and the ones it could not, because no Discord account is
 * linked to their forum account. Both name recipients by {@see CavbotRecipient::key()}.
 */
final class CavbotDelivery
{
    /**
     * @param  list<string>  $sent
     * @param  list<string>  $unknown
     */
    public function __construct(
        public readonly array $sent,
        public readonly array $unknown,
    ) {}
}
