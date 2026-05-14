<?php

namespace App\Exports;

use App\Models\Service;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class ServiceExport implements FromCollection, WithHeadings
{
    /**
    * @return \Illuminate\Support\Collection
    */
    public function collection()
    {
        return Service::select(
            'service_code',
            'type',
            'customer_name',
            'laptop_brand',
            'total_cost',
            'status',
            'created_at'
        )->get();
    }

    public function headings(): array
    {
        return [
            'Kode Servis',
            'Tipe',
            'Customer',
            'Laptop',
            'Total',
            'Status',
            'Tanggal'
        ];
    }
}
