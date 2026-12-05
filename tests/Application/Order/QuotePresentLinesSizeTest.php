<?php

namespace Tests\Application\Order;

use App\Application\Order\Query\QuoteOrderUseCase;
use App\Domain\Core\Order\Enum\OrderLineType;
use App\Domain\Core\Order\ValueObject\OrderLine;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

final class QuotePresentLinesSizeTest extends TestCase
{
    public function test_presentLines_прокидывает_size_code_и_size_label(): void
    {
        $useCase = (new ReflectionClass(QuoteOrderUseCase::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(QuoteOrderUseCase::class, 'presentLines');

        $presented = $method->invoke(
            $useCase,
            [
                new OrderLine(
                    productId: 11,
                    name: 'Ролл · Средний',
                    unitPriceKopecks: 35000,
                    quantity: 1,
                    lineType: OrderLineType::Regular,
                    sizeCode: 'M',
                    sizeLabel: 'Средний',
                ),
            ],
            [],
        );

        $this->assertSame('M', $presented[0]['size_code']);
        $this->assertSame('Средний', $presented[0]['size_label']);
        $this->assertSame('M', $presented[0]['payload']['size_code']);
        $this->assertSame('Средний', $presented[0]['payload']['size_label']);
    }
}
