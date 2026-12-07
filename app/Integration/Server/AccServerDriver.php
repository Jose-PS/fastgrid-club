<?php

declare(strict_types=1);

namespace App\Integration\Server;

use App\Integration\Server\Data\AccCatalog;
use App\Integration\Server\Data\AccConfig;
use App\Integration\Server\Data\OperationResult;

interface AccServerDriver
{
    public function accCatalog(): AccCatalog;

    public function accConfig(): AccConfig;

    public function applyAcc(AccConfig $config): OperationResult;
}
