<?php

use App\Models\Trooper;

// The forum PM beside a trooper's name (#1228) goes to their forum username, and only when a forum account is linked.

it('addresses a trooper with a linked forum account by their username', function () {
    expect((new Trooper(['cav_id' => 4012, 'username' => 'Someone.X', 'forum_user_id' => 77]))->pmRecipient())->toBe('Someone.X');
});

it('addresses nobody without a linked forum account, or without a username', function (array $attributes) {
    expect((new Trooper(['cav_id' => 4012, ...$attributes]))->pmRecipient())->toBeNull();
})->with([
    'no forum account' => [['username' => 'Someone.X', 'forum_user_id' => null]],
    'no username' => [['username' => null, 'forum_user_id' => 77]],
    'a blank username' => [['username' => '  ', 'forum_user_id' => 77]],
]);

it('addresses no tutorial practice trooper, whose name is made up and has no forum account', function () {
    expect((new Trooper(['cav_id' => 91_000_001, 'username' => 'Demo.K', 'forum_user_id' => null]))->pmRecipient())->toBeNull();
});
