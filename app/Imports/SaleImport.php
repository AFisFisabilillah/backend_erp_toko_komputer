<?php

namespace App\Imports;

use App\Models\Sale;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class SaleImport implements ToModel, WithHeadingRow, WithCalculatedFormulas
{
    /**
    * @param array $row
    *
    * @return \Illuminate\Database\Eloquent\Model|null
    */
    public function model(array $row)
    {
        $subtotalPrice = $this->integerValue($row['subtotal_price'] ?? $row['subtotal'] ?? $row['total_price'] ?? $row['total'] ?? 0);
        $discountType = $this->discountType($row['discount_type'] ?? null);
        $discountValue = $this->integerValue($row['discount_value'] ?? 0);
        $discountAmount = $row['discount_amount'] ?? null;

        if ($discountAmount === null || $discountAmount === '') {
            $discountAmount = $this->calculateDiscountAmount($discountType, $discountValue, $subtotalPrice);
        } else {
            $discountAmount = $this->integerValue($discountAmount);
        }

        if ($discountAmount > $subtotalPrice) {
            throw new \InvalidArgumentException('Diskon tidak boleh lebih besar dari subtotal.');
        }

        $totalPrice = $row['total_price'] ?? $row['total'] ?? null;
        $totalPrice = ($totalPrice === null || $totalPrice === '')
            ? $subtotalPrice - $discountAmount
            : $this->integerValue($totalPrice);

        return new Sale([
            'invoice_number' => 'INV-'. now()->format('YmdHis') . '-' . Str::upper(Str::random(4)),
            'customer_name' => $row['customer_name'] ?? $row['customer'] ?? null,
            'subtotal_price' => $subtotalPrice,
            'discount_type' => $discountType,
            'discount_value' => $discountValue,
            'discount_amount' => $discountAmount,
            'total_price' => $totalPrice,
            'payment_method' => $row['payment_method'],
        ]);
    }

    private function calculateDiscountAmount(?string $type, int $value, int $subtotal): int
    {
        if ($value <= 0 || $type === null) {
            return 0;
        }

        return match ($type) {
            'nominal' => $value,
            'percent' => (int) round($subtotal * $value / 100),
            default => throw new \InvalidArgumentException('Tipe diskon tidak valid.'),
        };
    }

    private function integerValue(mixed $value): int
    {
        return (int) preg_replace('/[^0-9]/', '', (string) $value);
    }

    private function discountType(mixed $value): ?string
    {
        $value = strtolower(trim((string) $value));

        return $value === '' ? null : $value;
    }
}
