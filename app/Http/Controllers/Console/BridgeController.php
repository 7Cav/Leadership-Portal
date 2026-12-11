<?php

namespace App\Http\Controllers\Console;

use App\Commands\Console\CheckConsoleSession;
use App\Commands\Console\ClaimConsoleSession;
use App\Commands\Console\CloseConsoleSession;
use App\Commands\Console\ConsoleRefused;
use App\Commands\Console\RecordConsoleLine;
use App\Http\Controllers\Controller;
use App\Models\ConsoleSessionEnd;
use App\Repositories\ConsoleSessionRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The internal endpoints the developer console's bridge calls (#834), signed ({@see VerifyConsoleBridge}) and outside
 * the web middleware: no portal session, no CSRF token. Orchestration only: each step is a Command.
 */
class BridgeController extends Controller
{
    public function __construct(private readonly ConsoleSessionRepository $sessions) {}

    public function claim(Request $request, ClaimConsoleSession $claim): JsonResponse
    {
        $data = $request->validate([
            'session' => ['required', 'integer', 'min:1'],
            'token' => ['required', 'string', 'max:200'],
        ]);

        try {
            $session = $claim->handle((int) $data['session'], $data['token']);
        } catch (ConsoleRefused) {
            return response()->json(['refused' => true], 403);
        }

        return response()->json([
            'id' => $session->id,
            'user' => $session->user->username,
            'tab' => $session->tab,
            'expires_at' => $session->expires_at->toIso8601String(),
        ]);
    }

    public function line(Request $request, int $session, RecordConsoleLine $record): JsonResponse
    {
        // From the raw body, not the input bag: the global TrimStrings would trim the line and drop bidi controls,
        // and the audit log keeps exactly what was on screen. An empty Enter is a line too. The bridge refuses to run
        // a line longer than 10,000 characters, so nothing longer is ever sent; `keys` comes only when it differs.
        $payload = json_decode($request->getContent(), true);
        $line = is_array($payload) ? ($payload['line'] ?? null) : null;
        $keys = is_array($payload) ? ($payload['keys'] ?? null) : null;
        if (! is_string($line) || mb_strlen($line) > 10000 || ($keys !== null && (! is_string($keys) || mb_strlen($keys) > 10000))) {
            return response()->json(['message' => 'The line, and the keys if given, must each be a string of at most 10,000 characters.'], 422);
        }
        $open = $this->sessions->find($session) ?? abort(404);

        try {
            $command = $record->handle($open, $line, $keys);
        } catch (ConsoleRefused) {
            return response()->json(['refused' => true], 409);
        }

        return response()->json(['recorded' => $command->id]);
    }

    public function alive(int $session, CheckConsoleSession $check): JsonResponse
    {
        $open = $this->sessions->find($session) ?? abort(404);
        $ended = $check->handle($open);

        return response()->json($ended === null ? ['ok' => true] : ['ok' => false, 'ended' => $ended->value]);
    }

    public function close(Request $request, int $session, CloseConsoleSession $close): JsonResponse
    {
        $data = $request->validate([
            'ended' => ['required', Rule::enum(ConsoleSessionEnd::class)->only(ConsoleSessionEnd::reportable())],
        ]);
        $open = $this->sessions->find($session) ?? abort(404);

        $close->handle($open, ConsoleSessionEnd::from($data['ended']));

        return response()->json(['ended' => $open->ended?->value]);
    }
}
