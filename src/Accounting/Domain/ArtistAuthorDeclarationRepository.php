<?php

declare(strict_types=1);

namespace App\Accounting\Domain;

interface ArtistAuthorDeclarationRepository
{
    public function add(ArtistAuthorDeclaration $declaration): void;

    public function remove(ArtistAuthorDeclaration $declaration): void;

    public function find(int $year): ?ArtistAuthorDeclaration;

    /**
     * @return array<int, ArtistAuthorDeclaration>
     */
    public function byYear(): array;
}
