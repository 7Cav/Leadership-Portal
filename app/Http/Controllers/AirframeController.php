<?php

namespace App\Http\Controllers;

use App\Commands\Airframes\AirframeForbiddenException;
use App\Commands\Airframes\InvalidAirframeException;
use App\Commands\Airframes\SetAirframeList;
use App\Commands\Airframes\SetTrooperAirframe;
use App\Commands\Airframes\SetUnitArms;
use App\Models\AirframeKind;
use App\Models\AirframeList;
use App\Repositories\UnitRepository;
use App\Rollcall\SectionAirframes;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Airframes and vehicles (17DEC26): what a unit flies or drives and its approved list on Unit settings, and each trooper's pick on the
 * roll call. Each write is an audited Command whose handler checks the actor commands the unit (AD-8, AD-16); a view-as
 * preview is refused before it gets here (`ReadOnlyWhileViewingAs`). Answers JSON: 403 when the actor does not command
 * the unit (one answer whether or not it exists), 422 with the reason when the change breaks a rule.
 */
class AirframeController extends Controller
{
    /**
     * Save the unit's approved list: `kind` (`airframe` or `vehicle`) and `items`, the names in order. No names removes
     * the unit's own list. Answers the Admin tab's `airframes` prop as it now stands.
     */
    public function list(Request $request, int $unit, SetAirframeList $command, SectionAirframes $airframes, UnitRepository $units): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'kind' => ['required', Rule::enum(AirframeKind::class)],
            'items' => ['present', 'array', 'max:'.(AirframeList::MAX_ITEMS * 2)],
            'items.*' => ['nullable', 'string', 'max:200'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        return $this->attempt(
            fn () => $command->handle($request->user(), $unit, AirframeKind::from((string) $request->input('kind')), array_map(fn ($item) => (string) $item, (array) $request->input('items', []))),
            fn () => ['airframes' => $airframes->rosterProps($units->find($unit), true, afterSave: true)],
        );
    }

    /**
     * Tick what the unit flies or drives (19DEC26): `aviation`, `armor` and `combined_arms`, each true or false. Answers
     * Unit settings' `arms` prop as it now stands, and its `airframes` prop, which a tick can show or hide.
     */
    public function arms(Request $request, int $unit, SetUnitArms $command, SectionAirframes $airframes, UnitRepository $units): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'aviation' => ['required', 'boolean'],
            'armor' => ['required', 'boolean'],
            'combined_arms' => ['required', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        return $this->attempt(
            fn () => $command->handle($request->user(), $unit, $request->boolean('aviation'), $request->boolean('armor'), $request->boolean('combined_arms')),
            fn () => [
                'arms' => $airframes->armsProps($units->find($unit), true),
                'airframes' => $airframes->rosterProps($units->find($unit), true),
            ],
        );
    }

    /**
     * Pick a trooper's airframe or vehicle (`airframe`, a name on the section's list) or clear it (null). Answers the
     * trooper's pick as it now stands.
     */
    public function trooper(Request $request, int $unit, SetTrooperAirframe $command, SectionAirframes $airframes): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'trooper_id' => ['required', 'integer'],
            'airframe' => ['present', 'nullable', 'string', 'max:'.AirframeList::MAX_NAME],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        $trooperId = (int) $request->input('trooper_id');

        return $this->attempt(
            fn () => $command->handle($request->user(), $unit, $trooperId, $request->input('airframe')),
            fn () => ['trooperId' => $trooperId, 'airframe' => $airframes->namesFor([$trooperId])[$trooperId] ?? null],
        );
    }

    private function attempt(Closure $write, Closure $answer): JsonResponse
    {
        try {
            $write();
        } catch (AirframeForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidAirframeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error saving the airframes. Try again in a moment.'], 500);
        }

        return response()->json($answer());
    }
}
