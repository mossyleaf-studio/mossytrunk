<?php

declare(strict_types=1);

namespace App\Tests\Support\WorkspaceFilters;

use Doctrine\DBAL\Driver\Middleware\AbstractConnectionMiddleware;
use Doctrine\DBAL\Driver\Result;
use Doctrine\DBAL\Driver\Statement;

final class NeutralisingConnection extends AbstractConnectionMiddleware
{
    public function prepare(string $sql): Statement
    {
        return parent::prepare(self::neutralised($sql));
    }

    public function query(string $sql): Result
    {
        return parent::query(self::neutralised($sql));
    }

    private static function neutralised(string $sql): string
    {
        return NeutralisedFilters::$sql ? (string) preg_replace('/((?:\w+\.)?workspace_id) = (\?|:workspace)/', '($1 = $2 OR TRUE)', $sql) : $sql;
    }
}
