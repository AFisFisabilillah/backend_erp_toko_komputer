# Issue: Tambahkan Skema Potongan Harga pada Sales/Penjualan

## Latar Belakang

Pada proses penjualan, pembeli sering meminta harga diturunkan atau penjual memberikan potongan harga. Sistem sales saat ini belum memiliki skema diskon/potongan harga. Total penjualan dihitung langsung dari `price * qty` per produk tanpa menyimpan nilai sebelum diskon, nilai diskon, dan total akhir setelah diskon.

Fitur ini perlu diterapkan ke seluruh alur yang berkaitan dengan sales, termasuk create, update, list, detail, dashboard, import, dan export.

## Kondisi Saat Ini

- `sales.total_price` menyimpan total akhir, tetapi belum ada informasi diskon.
- `sale_items.subtotal` dihitung dari `product.price * qty`.
- `SaleRequest` belum menerima input diskon.
- `SaleResource` dan `SaleDetailResource` belum menampilkan diskon.
- `SaleExport` hanya mengekspor invoice, customer, total, payment method, dan tanggal.
- `SaleImport` hanya mengimpor data header sales, belum mendukung diskon.
- Dashboard memakai `sales.total_price` sebagai nilai revenue.

## Tujuan

Membuat skema potongan harga untuk penjualan agar sistem dapat:

- Menyimpan subtotal sebelum diskon.
- Menyimpan potongan harga pada level transaksi.
- Opsional menyimpan potongan harga pada level item produk bila dibutuhkan.
- Menghitung total akhir setelah diskon secara konsisten.
- Menampilkan data diskon pada API response.
- Mendukung diskon pada import dan export sales.
- Memastikan dashboard memakai total akhir setelah diskon.

## Scope Perubahan

### 1. Database

Buat migration baru untuk menambahkan field diskon pada tabel sales.

Field yang disarankan:

- `sales.subtotal_price` unsigned big integer default `0`
- `sales.discount_type` enum/string nullable, pilihan: `nominal`, `percent`
- `sales.discount_value` unsigned big integer default `0`
- `sales.discount_amount` unsigned big integer default `0`
- `sales.total_price` tetap digunakan sebagai total akhir setelah diskon

Jika diskon per item ingin didukung, tambahkan juga field pada `sale_items`:

- `sale_items.discount_type` nullable
- `sale_items.discount_value` unsigned big integer default `0`
- `sale_items.discount_amount` unsigned big integer default `0`
- `sale_items.subtotal_before_discount` unsigned big integer default `0`
- `sale_items.subtotal` tetap digunakan sebagai subtotal akhir item setelah diskon

Catatan: minimal yang wajib adalah diskon level transaksi. Diskon per item bisa dikerjakan bila frontend membutuhkan negosiasi per produk.

### 2. Model

Update model berikut:

- `app/Models/Sale.php`
    - Tambahkan field diskon ke `$fillable`.
    - Tambahkan cast integer untuk `subtotal_price`, `discount_value`, dan `discount_amount`.
    - Jika memakai diskon per item, update `withPivot()` agar memuat field diskon item.

- `app/Models/SaleItem.php`
    - Tambahkan field diskon item ke `$fillable` dan `$casts` jika diskon per item diterapkan.

### 3. Validasi Request

Update `app/Http/Requests/SaleRequest.php`.

Validasi yang disarankan:

- `discount_type`: nullable, in:nominal,percent
- `discount_value`: nullable, integer, min:0
- Jika `discount_type = percent`, `discount_value` maksimal `100`.
- Diskon nominal tidak boleh lebih besar dari subtotal transaksi.
- Jika memakai diskon per item:
    - `products.*.discount_type`: nullable, in:nominal,percent
    - `products.*.discount_value`: nullable, integer, min:0

### 4. Kalkulasi Sales

Update `app/Http/Controllers/SaleController.php` pada method:

- `store`
- `update`

Aturan kalkulasi:

1. Hitung subtotal item: `price * qty`.
2. Jika ada diskon item, kurangi subtotal item.
3. Jumlahkan semua subtotal item menjadi `subtotal_price`.
4. Hitung diskon transaksi:
    - `nominal`: `discount_amount = discount_value`
    - `percent`: `discount_amount = subtotal_price * discount_value / 100`
5. Pastikan `discount_amount` tidak lebih besar dari `subtotal_price`.
6. Hitung `total_price = subtotal_price - discount_amount`.
7. Simpan:
    - `subtotal_price`
    - `discount_type`
    - `discount_value`
    - `discount_amount`
    - `total_price`

Pastikan update sales tetap mengembalikan stok lama sebelum menghitung transaksi baru.

### 5. API Response

Update resource berikut:

- `app/Http/Resources/SaleResource.php`
- `app/Http/Resources/SaleDetailResource.php`

Field yang harus tampil:

- `subtotal_price`
- `discount_type`
- `discount_value`
- `discount_amount`
- `total_price`

Untuk detail produk, jika diskon item diterapkan, tampilkan:

- `subtotal_before_discount`
- `discount_type`
- `discount_value`
- `discount_amount`
- `subtotal`

### 6. Import Sales

Update `app/Imports/SaleImport.php`.

Kolom import yang disarankan:

- `customer_name`
- `payment_method`
- `subtotal_price`
- `discount_type`
- `discount_value`
- `discount_amount`
- `total_price`

Aturan:

- Jika `discount_amount` tidak dikirim, sistem menghitung dari `discount_type` dan `discount_value`.
- Jika `total_price` tidak dikirim, sistem menghitung dari `subtotal_price - discount_amount`.
- Validasi nilai diskon agar tidak lebih besar dari subtotal.
- Pesan response import di `SaleController::import()` harus menyebut sales/penjualan, bukan service.

Catatan lanjutan: import saat ini belum membuat detail item penjualan. Jika import detail item dibutuhkan, perlu format multi-row atau sheet terpisah untuk invoice dan item.

### 7. Export Sales

Update `app/Exports/SaleExport.php`.

Kolom export minimal:

- Invoice
- Customer
- Subtotal
- Discount Type
- Discount Value
- Discount Amount
- Total
- Payment Method
- Tanggal

Pastikan total yang diekspor adalah total akhir setelah diskon.

### 8. Filter dan Dashboard

Pastikan fitur berikut tetap menggunakan `total_price` sebagai total akhir setelah diskon:

- Filter `min_total` dan `max_total` pada `SaleController::index()`
- Revenue sales pada `DashboardController`
- Recent sales amount
- Average sales value
- Revenue chart

Jika frontend membutuhkan laporan nilai potongan, tambahkan summary:

- `totalDiscountSales`
- `grossSalesRevenue`
- `netSalesRevenue`

### 9. Backward Compatibility

Data lama harus tetap aman:

- `subtotal_price` untuk data lama dapat diset sama dengan `total_price`.
- `discount_type` nullable.
- `discount_value` default `0`.
- `discount_amount` default `0`.
- `total_price` data lama tidak berubah.

## Contoh Payload Create/Update

```json
{
  "customer_name": "Budi",
  "payment_method": "cash",
  "discount_type": "nominal",
  "discount_value": 50000,
  "products": [
    {
      "product_id": 1,
      "qty": 2
    }
  ]
}
```

Contoh diskon persen:

```json
{
  "customer_name": "Siti",
  "payment_method": "qris",
  "discount_type": "percent",
  "discount_value": 10,
  "products": [
    {
      "product_id": 3,
      "qty": 1
    }
  ]
}
```

## Acceptance Criteria

- User dapat membuat sales dengan potongan harga nominal.
- User dapat membuat sales dengan potongan harga persen.
- User dapat update sales dan nilai diskon dihitung ulang dengan benar.
- Sistem menolak diskon yang lebih besar dari subtotal.
- `total_price` selalu berisi total akhir setelah diskon.
- API list sales menampilkan ringkasan diskon.
- API detail sales menampilkan detail diskon.
- Export sales memiliki kolom subtotal, diskon, dan total akhir.
- Import sales dapat membaca kolom diskon dan menghitung total akhir.
- Dashboard revenue tetap memakai total akhir setelah diskon.
- Data lama tetap dapat dibaca tanpa error.

## File Terdampak

- `database/migrations/*_add_discount_fields_to_sales_table.php`
- `database/migrations/*_add_discount_fields_to_sale_items_table.php` jika diskon item diterapkan
- `app/Models/Sale.php`
- `app/Models/SaleItem.php`
- `app/Http/Requests/SaleRequest.php`
- `app/Http/Controllers/SaleController.php`
- `app/Http/Resources/SaleResource.php`
- `app/Http/Resources/SaleDetailResource.php`
- `app/Imports/SaleImport.php`
- `app/Exports/SaleExport.php`
- `app/Http/Controllers/DashboardController.php`

## Catatan Teknis

- Gunakan integer untuk nominal rupiah agar tidak terjadi masalah floating point.
- Untuk diskon persen, hasil perhitungan dibulatkan ke integer.
- Simpan `discount_amount` sebagai nilai final diskon agar laporan dan export konsisten walaupun rumus berubah di masa depan.
- Bungkus proses store/update sales dalam database transaction agar stok dan data sales tidak berbeda jika terjadi error.
