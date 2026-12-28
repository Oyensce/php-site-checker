<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Cli;

enum ExitCode: int
{
    case Success = 0;
    case Failure = 1;
    case Usage = 2;
}
