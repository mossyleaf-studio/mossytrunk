<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Persistence\Doctrine;

final class WriteDuringRead extends \LogicException
{
    /**
     * @param list<string> $entities
     */
    public function __construct(array $entities)
    {
        parent::__construct(sprintf('A read request changed entities it never saves (%s): a GET, HEAD or OPTIONS request writes nothing, move the change to a POST, PUT, PATCH or DELETE route.', implode(', ', $entities)));
    }
}
