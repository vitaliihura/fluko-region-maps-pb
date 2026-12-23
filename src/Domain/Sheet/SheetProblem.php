<?php

declare(strict_types=1);

namespace Fluko\Maps\Domain\Sheet;

defined('ABSPATH') || exit;

/** Why a sheet gave no data. The values are stored with the map. */
enum SheetProblem: string
{
    case BadLink = 'bad_link';
    case Closed = 'closed';
    case Missing = 'missing';
    case Large = 'large';
    case NoAnswer = 'no_answer';
    case NothingFound = 'nothing_found';
}
