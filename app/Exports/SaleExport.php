<?php

namespace App\Exports;

use App\Models\Sale;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SaleExport implements FromCollection, WithHeadings
{
    /**
    * @return \Illuminate\Support\Collection
    */
    public function collection()
    {
        return Sale::select(
            'invoice_number',
            'customer_name',
            'subtotal_price',
            'discount_type',
            'discount_value',
            'discount_amount',
            'total_price',
            'payment_method',
            'created_at'
        )->get();
    }

    public function headings(): array
    {
        return [
            'Invoice',
            'Customer',
            'Subtotal',
            'Discount Type',
            'Discount Value',
            'Discount Amount',
            'Total',
            'Payment Method',
            'Tanggal'
        ];
    }
}
