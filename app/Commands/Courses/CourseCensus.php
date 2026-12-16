<?php

namespace App\Commands\Courses;

use App\Integration\Cav\CavApi;
use App\Integration\Cav\Data\RosterType;

/**
 * The course census (#136): every "Graduated ..." line in the milpac history of every roster, current and past
 * members, grouped by what it most likely names, for a person to review into the course catalogue. Tooling only: it
 * decides nothing, merges only lines that differ in case, spacing or punctuation, and is run by hand.
 *
 * Two results, both kept off the repository: `courses`, one row per grouped course with its spellings and how often
 * each appears (no names), and `repeats`, the milpacs carrying the same course twice, so they can be corrected at the
 * source. The second names people, so the command writes it only to the private disk.
 */
class CourseCensus
{
    public function __construct(private readonly CavApi $cav) {}

    /**
     * @return array{courses: list<array{key: string, name: string, spellings: array<string, int>, graduates: int, first: ?string, last: ?string}>, repeats: list<array{cavId: int, username: ?string, course: string, dates: list<?string>}>}
     */
    public function run(): array
    {
        $troopers = [];

        foreach (RosterType::cases() as $roster) {
            array_push($troopers, ...$this->cav->fetchGraduations($roster));
        }

        return self::tally($troopers);
    }

    /**
     * @param  list<array{cavId: int, username: ?string, graduations: list<array{date: ?string, text: string}>}>  $troopers
     * @return array{courses: list<array{key: string, name: string, spellings: array<string, int>, graduates: int, first: ?string, last: ?string}>, repeats: list<array{cavId: int, username: ?string, course: string, dates: list<?string>}>}
     */
    public static function tally(array $troopers): array
    {
        $courses = [];
        $repeats = [];

        foreach ($troopers as $trooper) {
            $held = [];

            foreach ($trooper['graduations'] as $line) {
                $spelling = self::courseName($line['text']);
                $key = self::key($spelling);

                if ($key === '') {
                    continue;
                }

                $course = $courses[$key] ?? ['key' => $key, 'spellings' => [], 'graduates' => 0, 'first' => null, 'last' => null];
                $course['spellings'][$spelling] = ($course['spellings'][$spelling] ?? 0) + 1;
                $course['graduates']++;

                if ($line['date'] !== null) {
                    $course['first'] = $course['first'] === null ? $line['date'] : min($course['first'], $line['date']);
                    $course['last'] = $course['last'] === null ? $line['date'] : max($course['last'], $line['date']);
                }

                $courses[$key] = $course;
                $held[$key][] = $line['date'];
            }

            foreach ($held as $key => $dates) {
                if (count($dates) > 1) {
                    $repeats[] = ['cavId' => $trooper['cavId'], 'username' => $trooper['username'], 'course' => $key, 'dates' => $dates];
                }
            }
        }

        $out = [];

        foreach ($courses as $course) {
            arsort($course['spellings']);
            // The commonest spelling stands for the group; a reviewer renames it where the milpac words it otherwise.
            $out[] = ['key' => $course['key'], 'name' => (string) array_key_first($course['spellings']), ...array_diff_key($course, ['key' => true])];
        }

        usort($out, fn (array $a, array $b) => $b['graduates'] <=> $a['graduates'] ?: strcmp($a['key'], $b['key']));

        return ['courses' => $out, 'repeats' => $repeats];
    }

    /** "Graduated from the Arma 3 Basic Radio Communication Course." -> "Arma 3 Basic Radio Communication Course" */
    public static function courseName(string $line): string
    {
        $name = preg_replace('/^graduated\s+(?:from\s+)?(?:the\s+)?/i', '', trim($line)) ?? '';

        return trim(rtrim(preg_replace('/\s+/', ' ', $name) ?? '', '.!'));
    }

    /** Case, spacing and punctuation ignored: "ARMA3 BRC" and "Arma 3 B.R.C." are one key. */
    public static function key(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', mb_strtolower($name)) ?? '';
    }
}
