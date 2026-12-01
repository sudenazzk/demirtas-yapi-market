<?php

declare(strict_types=1);

function calculateInvoiceLine(float $quantity, float $unitPrice, float $lineDiscountPercent, float $vatRate): array
{
    $subtotal = round($quantity * $unitPrice, 4);
    $discount = round($subtotal * $lineDiscountPercent / 100, 4);
    $net = round($subtotal - $discount, 4);
    $vat = round($net * $vatRate / 100, 4);
    $total = round($net + $vat, 4);

    return compact('subtotal', 'discount', 'net', 'vat', 'total');
}

function assertSame(string $name, float $actual, float $expected): void
{
    if (abs($actual - $expected) > 0.0001) {
        throw new RuntimeException("$name hatali: beklenen $expected, gelen $actual");
    }
    echo "PASS $name\n";
}

$mixed = calculateInvoiceLine(2, 100, 10, 20);
assertSame('Satir iskontosu', $mixed['discount'], 20);
assertSame('Satir KDV', $mixed['vat'], 36);
assertSame('Satir toplam', $mixed['total'], 216);

$vat10 = calculateInvoiceLine(1, 100, 0, 10);
assertSame('KDV 10', $vat10['vat'], 10);

$vat1 = calculateInvoiceLine(1, 100, 0, 1);
assertSame('KDV 1', $vat1['vat'], 1);
