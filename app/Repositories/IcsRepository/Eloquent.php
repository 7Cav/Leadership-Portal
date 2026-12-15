<?php

namespace App\Repositories\IcsRepository;

use App\Models\ArtifactType;
use App\Models\IcsAutoAdd;
use App\Models\IcsBotSend;
use App\Models\IcsKindOverride;
use App\Models\IcsRecord;
use App\Models\IcsStart;
use App\Repositories\IcsRepository;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class Eloquent implements IcsRepository
{
    public function recordsIn(int $unitId, array $trooperIds): Collection
    {
        return $trooperIds === [] ? collect() : IcsRecord::query()
            ->with('sentBy')
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->get()
            ->keyBy('trooper_id');
    }

    public function findRecord(int $trooperId, int $unitId): ?IcsRecord
    {
        return IcsRecord::query()->with(['trooper', 'unit', 'sentBy'])->where('trooper_id', $trooperId)->where('unit_id', $unitId)->first();
    }

    public function markSent(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsRecord
    {
        $record = IcsRecord::query()->firstOrCreate(
            ['trooper_id' => $trooperId, 'unit_id' => $unitId],
            ['sent_at' => $at, 'sent_by' => $by, 'sent_via' => IcsRecord::VIA_MANUAL],
        );

        return $record->load(['trooper', 'unit']);
    }

    public function unmark(int $trooperId, int $unitId): ?IcsRecord
    {
        $record = $this->findRecord($trooperId, $unitId);
        $record?->delete();

        return $record;
    }

    public function startsIn(int $unitId, array $trooperIds, CarbonInterface $since): Collection
    {
        return $trooperIds === [] ? collect() : IcsStart::query()
            ->with('startedBy')
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->where('started_at', '>=', $since)
            ->get()
            ->keyBy('trooper_id');
    }

    public function start(int $trooperId, int $unitId, CarbonInterface $at, ?int $by): IcsStart
    {
        return IcsStart::query()->updateOrCreate(
            ['trooper_id' => $trooperId, 'unit_id' => $unitId],
            ['started_at' => $at, 'started_by' => $by],
        );
    }

    public function kindsIn(int $unitId, array $trooperIds): Collection
    {
        return $trooperIds === [] ? collect() : IcsKindOverride::query()
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->get()
            ->keyBy('trooper_id');
    }

    public function findKind(int $trooperId, int $unitId): ?IcsKindOverride
    {
        return IcsKindOverride::query()->with(['trooper', 'unit'])->where('trooper_id', $trooperId)->where('unit_id', $unitId)->first();
    }

    public function setKind(int $trooperId, int $unitId, ArtifactType $type, ?string $fromUnit, ?int $by): IcsKindOverride
    {
        $kind = IcsKindOverride::query()->updateOrCreate(
            ['trooper_id' => $trooperId, 'unit_id' => $unitId],
            ['type' => $type, 'from_unit' => $fromUnit, 'set_by' => $by],
        );

        return $kind->load(['trooper', 'unit']);
    }

    public function clearKind(int $trooperId, int $unitId): ?IcsKindOverride
    {
        $kind = $this->findKind($trooperId, $unitId);
        $kind?->delete();

        return $kind;
    }

    public function botSendsIn(int $unitId, array $trooperIds): Collection
    {
        return $trooperIds === [] ? collect() : IcsBotSend::query()
            ->with('requestedBy')
            ->where('unit_id', $unitId)
            ->whereIn('trooper_id', $trooperIds)
            ->get()
            ->keyBy('trooper_id');
    }

    public function findBotSend(int $id): ?IcsBotSend
    {
        return IcsBotSend::query()->with(['trooper', 'unit', 'requestedBy'])->find($id);
    }

    public function findBotSendFor(int $trooperId, int $unitId): ?IcsBotSend
    {
        return IcsBotSend::query()->with(['trooper', 'unit', 'requestedBy'])->where('trooper_id', $trooperId)->where('unit_id', $unitId)->first();
    }

    public function queueBotSend(int $trooperId, int $unitId, ?int $by, string $title, string $message, array $recipientIds, ?array $acting): ?IcsBotSend
    {
        $values = [
            'requested_by' => $by,
            'status' => IcsBotSend::QUEUED,
            'title' => $title,
            'message' => $message,
            'recipient_ids' => array_values($recipientIds),
            'conversation_id' => null,
            'error' => null,
            'attempts' => 0,
            'acting' => $acting,
            'sent_at' => null,
        ];

        try {
            return DB::transaction(function () use ($trooperId, $unitId, $values) {
                $current = IcsBotSend::query()->where('trooper_id', $trooperId)->where('unit_id', $unitId)->lockForUpdate()->first();

                if ($current === null) {
                    return IcsBotSend::query()->create(['trooper_id' => $trooperId, 'unit_id' => $unitId, ...$values])->load(['trooper', 'unit']);
                }

                if ($current->status !== IcsBotSend::FAILED) {
                    return null;
                }

                $current->fill($values)->save();

                return $current->load(['trooper', 'unit']);
            });
        } catch (UniqueConstraintViolationException) {
            // Another leader queued it between the read and the insert.
            return null;
        }
    }

    public function startBotSend(int $id): ?IcsBotSend
    {
        $updated = IcsBotSend::query()->whereKey($id)->where('status', IcsBotSend::QUEUED)
            ->update(['status' => IcsBotSend::SENDING, 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

        return $updated === 1 ? $this->findBotSend($id) : null;
    }

    public function finishBotSend(int $id, int $conversationId, CarbonInterface $at): IcsRecord
    {
        $send = IcsBotSend::query()->findOrFail($id);
        $send->fill(['status' => IcsBotSend::SENT, 'conversation_id' => $conversationId, 'sent_at' => $at, 'error' => null])->save();

        $record = IcsRecord::query()->firstOrCreate(
            ['trooper_id' => $send->trooper_id, 'unit_id' => $send->unit_id],
            ['sent_at' => $at, 'sent_by' => $send->requested_by, 'sent_via' => IcsRecord::VIA_BOT, 'conversation_id' => $conversationId],
        );

        return $record->load(['trooper', 'unit']);
    }

    public function failBotSend(int $id, string $error, bool $final): IcsBotSend
    {
        $send = IcsBotSend::query()->findOrFail($id);
        $send->fill(['status' => $final ? IcsBotSend::FAILED : IcsBotSend::QUEUED, 'error' => mb_substr($error, 0, 255)])->save();

        return $send->load(['trooper', 'unit']);
    }

    public function addBotRecipients(int $id, array $forumUserIds): IcsBotSend
    {
        $send = IcsBotSend::query()->findOrFail($id);
        $send->recipient_ids = array_values(array_unique([...array_map('intval', (array) $send->recipient_ids), ...array_map('intval', $forumUserIds)]));
        $send->save();

        return $send->load(['trooper', 'unit']);
    }

    public function autoAddsOn(array $unitIds): Collection
    {
        return $unitIds === [] ? collect() : IcsAutoAdd::query()->with('user')->whereIn('unit_id', $unitIds)->orderBy('id')->get();
    }

    public function findAutoAdd(int $userId, int $unitId): ?IcsAutoAdd
    {
        return IcsAutoAdd::query()->with(['user', 'unit'])->where('user_id', $userId)->where('unit_id', $unitId)->first();
    }

    public function setAutoAdd(int $userId, int $unitId): IcsAutoAdd
    {
        return IcsAutoAdd::query()->firstOrCreate(['user_id' => $userId, 'unit_id' => $unitId])->load(['user', 'unit']);
    }

    public function clearAutoAdd(int $userId, int $unitId): ?IcsAutoAdd
    {
        $row = $this->findAutoAdd($userId, $unitId);
        $row?->delete();

        return $row;
    }
}
