<?php

declare(strict_types=1);

namespace Oyensce\SiteChecker\Check;

enum CheckStatus: string
{
    case Ok = 'ok';
    case Failed = 'failed';
}
