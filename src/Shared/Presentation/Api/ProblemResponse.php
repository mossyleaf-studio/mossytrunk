<?php

declare(strict_types=1);

namespace App\Shared\Presentation\Api;

use Symfony\Component\HttpFoundation\JsonResponse;

final class ProblemResponse extends JsonResponse
{
    public function __construct(string $title, int $status, string $detail, ?string $field = null)
    {
        $violations = null === $field ? [] : ['violations' => [['propertyPath' => $field, 'title' => $detail]]];

        parent::__construct(['title' => $title, 'status' => $status, 'detail' => $detail] + $violations, $status, ['Content-Type' => 'application/problem+json']);
    }
}
