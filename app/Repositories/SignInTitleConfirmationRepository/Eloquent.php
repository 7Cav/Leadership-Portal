<?php

namespace App\Repositories\SignInTitleConfirmationRepository;

use App\Models\SignInTitleConfirmation;
use App\Repositories\SignInTitleConfirmationRepository;
use Illuminate\Support\Collection;

class Eloquent implements SignInTitleConfirmationRepository
{
    public function all(): Collection
    {
        return SignInTitleConfirmation::query()->with('confirmedBy')->get()->keyBy('title_key');
    }

    public function find(string $title): ?SignInTitleConfirmation
    {
        return SignInTitleConfirmation::query()->where('title_key', SignInTitleConfirmation::keyFor($title))->first();
    }

    public function confirm(string $title, string $reason, int $userId): SignInTitleConfirmation
    {
        return SignInTitleConfirmation::query()->updateOrCreate(
            ['title_key' => SignInTitleConfirmation::keyFor($title)],
            ['title' => trim($title), 'reason' => trim($reason), 'confirmed_by' => $userId],
        );
    }

    public function remove(string $title): ?SignInTitleConfirmation
    {
        $row = $this->find($title);
        $row?->delete();

        return $row;
    }
}
