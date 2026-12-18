<?php

declare(strict_types=1);

namespace App\Shared\Presentation;

final class TimeLimit
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function allow(int $seconds, callable $work): mixed
    {
        $previous = (int) ini_get('max_execution_time');
        set_time_limit($seconds);

        try {
            return $work();
        } finally {
            set_time_limit($previous);
        }
    }
}
