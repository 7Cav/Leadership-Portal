<?php

namespace App\Repositories;

use DateTimeImmutable;

/**
 * One skill badge on a trooper's milpac, as {@see TrooperQualificationRepository::sync()} stores it: the award's name,
 * its citation, the text of the service records dated the day it was awarded, the aviation course passed in the days
 * before it, the date, the image and its id on the
 * milpac. Only the name is required.
 */
final readonly class TrooperQualificationWrite
{
    public function __construct(
        public string $name,
        public ?string $details = null,
        public ?string $sameDayRecords = null,
        public ?string $priorCourse = null,
        public ?DateTimeImmutable $awardedOn = null,
        public ?string $imageUrl = null,
        public ?string $uid = null,
    ) {}
}
