<?php

declare(strict_types=1);

namespace App\Commission\Application\GenerateDocument;

use App\Commission\Application\Document\DocumentData;
use App\Commission\Application\Document\LineData;
use App\Commission\Domain\Commission;
use App\Commission\Domain\CommissionLine;
use App\Commission\Domain\CustomerKind;
use App\Commission\Domain\DocumentKind;
use App\Commission\Domain\IssuedNumber;
use App\Commission\Domain\SellerDetails;

final class CommissionData
{
    public static function of(Commission $commission, DocumentKind $kind, SellerDetails $seller, IssuedNumber $issued): DocumentData
    {
        $customer = $commission->customer();

        return new DocumentData(
            $kind,
            $issued,
            $commission->paidOn() ?? $issued->on->modify(\sprintf('+%d days', $seller->paymentDays())),
            $seller,
            $customer->name(),
            $customer->address(),
            $customer->contact(),
            CustomerKind::Business === $customer->kind() ? $customer->business() : null,
            $commission->title(),
            $commission->date(),
            array_map(static fn (CommissionLine $line): LineData => new LineData($line->name(), $line->details(), $line->quantity(), $line->unitPrice(), $line->total()), $commission->lines()),
        );
    }
}
