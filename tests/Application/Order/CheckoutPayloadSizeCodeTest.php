<?php

namespace Tests\Application\Order;

use App\Application\Order\Checkout\CheckoutPayload;
use PHPUnit\Framework\TestCase;

final class CheckoutPayloadSizeCodeTest extends TestCase
{
    public function test_toDto_прокидывает_size_code_и_size_label(): void
    {
        $dto = CheckoutPayload::toDto($this->validatedBody([
            [
                'product_id' => 11,
                'quantity' => 1,
                'kind' => 'product',
                'size_code' => ' M ',
                'size_label' => ' Средний ',
            ],
            [
                'product_id' => 11,
                'quantity' => 2,
                'kind' => 'product',
                'size_code' => 'L',
                'size_label' => 'Большой',
            ],
        ]));

        $this->assertSame('M', $dto->lines[0]['size_code']);
        $this->assertSame('Средний', $dto->lines[0]['size_label']);
        $this->assertSame('L', $dto->lines[1]['size_code']);
        $this->assertSame('Большой', $dto->lines[1]['size_label']);
        $this->assertSame(11, $dto->lines[0]['product_id']);
        $this->assertSame(11, $dto->lines[1]['product_id']);
    }

    public function test_toDto_без_размера_не_кладёт_пустой_size_code(): void
    {
        $dto = CheckoutPayload::toDto($this->validatedBody([
            [
                'product_id' => 50,
                'quantity' => 1,
                'kind' => 'product',
                'size_code' => '',
                'size_label' => null,
            ],
        ]));

        $this->assertArrayNotHasKey('size_code', $dto->lines[0]);
        $this->assertArrayNotHasKey('size_label', $dto->lines[0]);
    }

    public function test_rules_объявляют_size_code_и_size_label(): void
    {
        $rules = CheckoutPayload::rules();

        $this->assertArrayHasKey('lines.*.size_code', $rules);
        $this->assertArrayHasKey('lines.*.size_label', $rules);
        $this->assertContains('nullable', $rules['lines.*.size_code']);
        $this->assertContains('nullable', $rules['lines.*.size_label']);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function validatedBody(array $lines): array
    {
        return [
            'branch_id' => 1,
            'lines' => $lines,
            'delivery_method' => 'pickup',
            'client' => [
                'kind' => 'guest',
                'name' => 'Тест',
                'phone' => '+70000000000',
            ],
            'payment_method' => 'cash',
            'gift_product_id' => null,
            'complement_selections' => [],
        ];
    }
}
