<?php

declare(strict_types=1);

namespace App\Integration\Application\Changelog;

final readonly class NoteItem
{
    public function __construct(public ?string $scope, public string $subject, public ?int $pullRequest)
    {
    }
}
