<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Presentation;

use App\Product\Presentation\Api\ProductPayload;
use App\Purchasing\Presentation\Api\SupplierOrderPayload;
use App\Shared\Presentation\Validation\BoundedListValidator;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\NotNull;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;

final class BoundedListTest extends TestCase
{
    public function testTheValidatorOnlyReadsItsOwnConstraint(): void
    {
        $this->expectException(UnexpectedTypeException::class);

        new BoundedListValidator()->validate([], new NotNull());
    }

    public function testTheCallbacksOfTheListPayloadsReportNothingOnAValidPayload(): void
    {
        $context = $this->createMock(ExecutionContextInterface::class);
        $context->expects(self::never())->method('buildViolation');

        new ProductPayload(sellingPrice: 100)->requireASellingPriceForAnArticle($context);
        new SupplierOrderPayload()->requireReceivedQuantities($context);
    }
}
