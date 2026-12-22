<?php

use App\Models\AwardGame;
use App\Models\Game;
use App\Models\QualificationBadge;
use App\Models\TrooperQualification;

it('counts wings for the aviation MOS codes, highest first, and the spurs and medical badges for theirs', function () {
    foreach (['15A', '153A', '155A', '155F', '15T', ' 153a '] as $mos) {
        expect(QualificationBadge::ladderFor($mos)[0])->toBe(QualificationBadge::MasterAviator);
    }

    expect(QualificationBadge::ladderFor('153A'))->toBe([
        QualificationBadge::MasterAviator, QualificationBadge::SeniorAviator, QualificationBadge::ArmyAviator,
        QualificationBadge::MasterAircrew, QualificationBadge::SeniorAircrew, QualificationBadge::Aircrew,
    ])
        ->and(QualificationBadge::ladderFor('19D'))->toBe([QualificationBadge::CavalrySpurs])
        ->and(QualificationBadge::ladderFor('68W'))->toBe([QualificationBadge::CombatMedical, QualificationBadge::ExpertFieldMedical])
        ->and(QualificationBadge::ladderFor('11B'))->toBe([])
        ->and(QualificationBadge::ladderFor(null))->toBe([]);
});

it('knows a badge by its award name on the milpac, ignoring case and spacing', function () {
    expect(QualificationBadge::fromAwardName('Army Aviator Badge'))->toBe(QualificationBadge::ArmyAviator)
        ->and(QualificationBadge::fromAwardName('  cavalry   spurs '))->toBe(QualificationBadge::CavalrySpurs)
        ->and(QualificationBadge::fromAwardName('Combat Infantry Badge 3rd Award'))->toBeNull();
});

it('knows the senior and master wings and the combat medical badge by their milpac names and their wiki names', function () {
    expect(QualificationBadge::fromAwardName('Senior Army Aviator Badge'))->toBe(QualificationBadge::SeniorAviator)
        ->and(QualificationBadge::fromAwardName('Senior Aviator Badge'))->toBe(QualificationBadge::SeniorAviator)
        ->and(QualificationBadge::fromAwardName('Master Army Aviator Badge'))->toBe(QualificationBadge::MasterAviator)
        ->and(QualificationBadge::fromAwardName('master aviator badge'))->toBe(QualificationBadge::MasterAviator)
        ->and(QualificationBadge::fromAwardName('Combat Field Medical Badge'))->toBe(QualificationBadge::CombatMedical)
        ->and(QualificationBadge::fromAwardName('Combat Medical Badge'))->toBe(QualificationBadge::CombatMedical)
        ->and(QualificationBadge::allNames())->toContain('Senior Army Aviator Badge', 'Senior Aviator Badge', 'Master Army Aviator Badge', 'Combat Field Medical Badge', 'Army Aviator Badge');
});

it('reads which game a citation or a service record names', function (string $text, array $games) {
    expect(AwardGame::named($text))->toBe($games);
})->with([
    ['Awarded for graduating the DCS ITW Ground School and Standard Communications classes', ['dcs']],
    ['Passed DCS Ground School Evaluation', ['dcs']],
    ['Arma 3 Advanced Flight Qualification Evaluation (Rotary)', ['arma-3']],
    ['Graduated Arma Reforger Aviation Ground School', ['arma-reforger']],
    ['Squad Basic Rotary Wing course', ['squad']],
    ['Served as a squad leader', []],
    ['Graduated Hell Let Loose Basic Armor Crewman Course', ['hell-let-loose']],
    ['Flew well', []],
    ['Star Citizen', ['star-citizen']],
    ['WARDOGS', ['wardogs']],
    // Plain "Arma" could be either Arma game, so it names neither.
    ['Arma flight school', []],
]);

it('counts an award only for the game it was earned in, from the citation, else the records of that day', function () {
    $dcs = new Game(['name' => 'DCS World', 'abbreviation' => 'DCS']);
    $reforger = new Game(['name' => 'Arma Reforger', 'abbreviation' => 'ARMA']);

    expect(AwardGame::counts('Graduated the DCS ITW Ground School', null, $dcs))->toBeTrue()
        ->and(AwardGame::counts('Graduated the DCS ITW Ground School', null, $reforger))->toBeFalse()
        ->and(AwardGame::counts(null, 'Passed DCS Ground School Evaluation', $dcs))->toBeTrue()
        ->and(AwardGame::counts(null, 'Passed DCS Ground School Evaluation', $reforger))->toBeFalse()
        // The citation wins over the records of the day.
        ->and(AwardGame::counts('Arma Reforger AGS', 'Passed DCS Ground School Evaluation', $reforger))->toBeTrue()
        // Nothing names a game, or the section plays none: it cannot be told apart, so it counts.
        ->and(AwardGame::counts(null, null, $dcs))->toBeTrue()
        ->and(AwardGame::counts('Graduated the DCS ITW Ground School', null, null))->toBeTrue();
});

it('reads the course passed before the award when the citation and that day name no game', function () {
    $dcs = new Game(['name' => 'DCS World', 'abbreviation' => 'DCS']);
    $foxhole = new Game(['name' => 'Foxhole', 'abbreviation' => 'FH']);

    expect(AwardGame::counts(null, 'Completed 11th Combat Mission', $dcs, 'Graduated DCS Basic Carrier Qualification Course'))->toBeTrue()
        ->and(AwardGame::counts(null, 'Completed 11th Combat Mission', $foxhole, 'Graduated DCS Basic Carrier Qualification Course'))->toBeFalse()
        // The day itself wins over the course before it.
        ->and(AwardGame::counts(null, 'Passed Foxhole Ground School Evaluation', $foxhole, 'Graduated DCS Ground School Course'))->toBeTrue();
});

it('knows the games the regiment flies nothing in', function (string $name, string $abbreviation, bool $flies) {
    expect(AwardGame::hasAircraft(new Game(['name' => $name, 'abbreviation' => $abbreviation])))->toBe($flies);
})->with([
    ['DCS World', 'DCS', true],
    ['Arma Reforger', 'ARMA', true],
    ['Squad', 'SQUAD', true],
    ['Battlefield 6', 'BF6', true],
    ['Foxhole', 'FH', true],
    ['Hell Let Loose', 'HLL', false],
    ['Hell Let Loose Vietnam', 'HLLV', false],
    ['Star Citizen', 'SC', false],
    ['WARDOGS', 'WD', false],
]);

it('never counts wings in a game the regiment flies nothing in, but still counts the other badges there', function () {
    $wardogs = new Game(['name' => 'WARDOGS', 'abbreviation' => 'WD']);
    $wings = new TrooperQualification(['award' => 'Army Aviator Badge']);
    $spurs = new TrooperQualification(['award' => 'Cavalry Spurs']);

    expect($wings->countsIn($wardogs))->toBeFalse()
        ->and($spurs->countsIn($wardogs))->toBeTrue()
        ->and($wings->countsIn(null))->toBeTrue();
});
