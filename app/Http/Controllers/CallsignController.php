<?php

namespace App\Http\Controllers;

use App\Authorization\ScopeResolver;
use App\Commands\Callsigns\CallsignForbiddenException;
use App\Commands\Callsigns\InvalidCallsignException;
use App\Commands\Callsigns\SetTrooperCallsign;
use App\Models\TrooperCallsign;
use App\Repositories\TrooperRepository;
use App\Rollcall\TrooperCallsigns;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * Aviator callsigns (17DEC26) on the trooper page: the AO's staff set the callsign of a trooper in it, with the story
 * of where it comes from or "Unknown", and for a trooper without wings in the AO's game, the HQ's override. An audited Command whose handler checks the actor is the AO's staff (AD-8,
 * AD-16); a view-as preview is refused before it gets here (`ReadOnlyWhileViewingAs`). Answers JSON: 403 when the
 * actor is not the AO's staff (one answer whether or not the trooper exists), 422 with the reason when the change
 * breaks a rule, else the page's `callsign` prop as it now stands.
 */
class CallsignController extends Controller
{
    public function update(Request $request, int $trooper, SetTrooperCallsign $command, TrooperCallsigns $callsigns, TrooperRepository $troopers, ScopeResolver $scope): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'callsign' => ['present', 'nullable', 'string', 'max:'.(TrooperCallsign::MAX_CALLSIGN * 2)],
            'story' => ['present', 'nullable', 'string', 'max:'.(TrooperCallsign::MAX_STORY * 2)],
            'story_unknown' => ['required', 'boolean'],
            'wings_override' => ['sometimes', 'boolean'],
        ]);

        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }

        try {
            $command->handle($request->user(), $trooper, $request->input('callsign'), $request->input('story'), $request->boolean('story_unknown'), $request->boolean('wings_override'));
        } catch (CallsignForbiddenException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (InvalidCallsignException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'The portal hit an error saving the callsign. Try again in a moment.'], 500);
        }

        // The handler let the write through, so the trooper exists and the actor is the AO's staff.
        return response()->json(['callsign' => $callsigns->panelProps($troopers->find($trooper), true, true)]);
    }
}
