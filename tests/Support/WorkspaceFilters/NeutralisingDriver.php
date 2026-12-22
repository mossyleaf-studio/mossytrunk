<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class NeutralisingDriver extends AbstractDriverMiddleware
{
    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        return new NeutralisingConnection(parent::connect($params));
    }
}
