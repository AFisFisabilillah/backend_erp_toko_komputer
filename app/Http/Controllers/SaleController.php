<?php

namespace App\Http\Controllers;

use App\Exports\SaleExport;
use App\Http\Requests\SaleRequest;
use App\Http\Resources\SaleDetailResource;
use App\Http\Resources\SaleResource;
use App\Imports\SaleImport;
use App\Models\Product;
use App\Models\Sale;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

class SaleController extends Controller
{
    public function index(Request $request)
    {
        $query = Sale::query();

        // 🔍 Search invoice / customer
        if ($search = $request->search) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%$search%")
                    ->orWhere('customer_name', 'like', "%$search%");
            });
        }

        // 📅 Range tanggal
        if ($request->date_from && $request->date_to) {
            $query->whereBetween('created_at', [
                $request->date_from . ' 00:00:00',
                $request->date_to . ' 23:59:59',
            ]);
        }


        if ($request->min_total) {
            $query->where('total_price', '>=', $request->min_total);
        }

        //  total
        if ($request->max_total) {
            $query->where('total_price', '<=', $request->max_total);
        }

        $sort = $request->get('sort', 'created_at');
        $order = $request->get('order', 'desc');

        $query->orderBy($sort, $order);

        return SaleResource::collection(
            $query->with('products')->paginate(
                $request->get('per_page', 10)
            )
        );
    }

    public function store(SaleRequest $request)
    {
        $data = $request->validated();

        return DB::transaction(function () use ($data) {
            $sale = Sale::create([
                'invoice_number' => 'INV-'. now()->format('YmdHis') . '-' . Str::upper(Str::random(4)),
                'customer_name' => $data['customer_name'] ?? null,
                'payment_method' => $data['payment_method'],
                'subtotal_price' => 0,
                'discount_type' => $data['discount_type'] ?? null,
                'discount_value' => (int) ($data['discount_value'] ?? 0),
                'discount_amount' => 0,
                'total_price' => 0,
            ]);

            $subtotalPrice = $this->syncSaleProducts($sale, $data['products']);
            $discountAmount = $this->calculateDiscountAmount(
                $data['discount_type'] ?? null,
                (int) ($data['discount_value'] ?? 0),
                $subtotalPrice,
                'discount_value'
            );

            $sale->update([
                'subtotal_price' => $subtotalPrice,
                'discount_type' => $data['discount_type'] ?? null,
                'discount_value' => (int) ($data['discount_value'] ?? 0),
                'discount_amount' => $discountAmount,
                'total_price' => $subtotalPrice - $discountAmount,
            ]);

            return new SaleResource($sale->load('products'));
        });
    }

    public function update(SaleRequest $request, Sale $sale)
    {
        $data = $request->validated();

        return DB::transaction(function () use ($data, $sale) {
            foreach ($sale->products as $product) {
                $product->increment('stok', $product->pivot->qty);
            }

            $sale->products()->detach();

            $subtotalPrice = $this->syncSaleProducts($sale, $data['products']);
            $discountAmount = $this->calculateDiscountAmount(
                $data['discount_type'] ?? null,
                (int) ($data['discount_value'] ?? 0),
                $subtotalPrice,
                'discount_value'
            );

            $sale->update([
                'customer_name' => $data['customer_name'] ?? null,
                'payment_method' => $data['payment_method'],
                'subtotal_price' => $subtotalPrice,
                'discount_type' => $data['discount_type'] ?? null,
                'discount_value' => (int) ($data['discount_value'] ?? 0),
                'discount_amount' => $discountAmount,
                'total_price' => $subtotalPrice - $discountAmount,
            ]);

            return new SaleResource($sale->load('products'));
        });
    }

    public function destroy(Sale $sale)
    {
        foreach ($sale->products as $product) {
            $product->increment('stok', $product->pivot->qty);
        }

        $sale->delete();

        return response()->json([
            'message' => 'Penjualan dipindahkan ke trash'
        ]);
    }


    public function destroyAll(Request $request)
    {
        $request->validate([
            "sales" => "required|array|min:1",
            "sales.*" => "required|exists:sales,id",
        ]);

        DB::transaction(function () use ($request) {
            Sale::whereIn('id', $request->sales)->delete();
        });

        return response()->json([
            'message' => 'Data penjualan berhasil dihapus'
        ], 200);
    }


    public function show(Sale $sale){
        return new SaleDetailResource($sale->load('products'));
    }

    public function trashed(Request $request){
        $sales = Sale::onlyTrashed()->paginate($request->per_page ?? 10);
        return SaleResource::collection($sales);
    }

    public function restore(int $id){
        DB::transaction(function () use ($id){
            Sale::onlyTrashed()->findOrFail($id)->restore();
        });
        return response()->json([
            "message" =>"Success restore penjualan"
        ]);
    }

    public function force(int $id){
        DB::transaction(function () use ($id){
            Sale::onlyTrashed()->findOrFail($id)->forceDelete();
        });
        return response()->json([
            "message" =>"Success delete penjualan"
        ]);
    }

    public function export()
    {
        return Excel::download(new SaleExport, 'sales.xlsx');
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|mimes:xlsx,xls,csv'
        ]);

        try {
            Excel::import(new SaleImport, $request->file('file'));
            return response()->json([
                'message'=> 'Data penjualan berhasil diimport!'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message'=> 'Data penjualan gagal diimport! ',
                "error" => $e->getMessage()
            ], 400);
        }
    }

    private function syncSaleProducts(Sale $sale, array $items): int
    {
        $subtotalPrice = 0;

        foreach ($items as $item) {
            $product = Product::findOrFail($item['product_id']);

            if ($product->stok < $item['qty']) {
                throw ValidationException::withMessages([
                    'products' => "Stok {$product->name} tidak cukup",
                ]);
            }

            $subtotalBeforeDiscount = (int) $product->price * (int) $item['qty'];
            $discountAmount = $this->calculateDiscountAmount(
                $item['discount_type'] ?? null,
                (int) ($item['discount_value'] ?? 0),
                $subtotalBeforeDiscount,
                'products.discount_value'
            );
            $subtotal = $subtotalBeforeDiscount - $discountAmount;
            $subtotalPrice += $subtotal;

            $product->decrement('stok', $item['qty']);

            $sale->products()->attach($product->id, [
                'qty' => $item['qty'],
                'price' => $product->price,
                'subtotal_before_discount' => $subtotalBeforeDiscount,
                'discount_type' => $item['discount_type'] ?? null,
                'discount_value' => (int) ($item['discount_value'] ?? 0),
                'discount_amount' => $discountAmount,
                'subtotal' => $subtotal,
            ]);
        }

        return $subtotalPrice;
    }

    private function calculateDiscountAmount(?string $type, int $value, int $subtotal, string $field): int
    {
        if ($value <= 0 || $type === null) {
            return 0;
        }

        $discountAmount = match ($type) {
            'nominal' => $value,
            'percent' => (int) round($subtotal * $value / 100),
            default => 0,
        };

        if ($discountAmount > $subtotal) {
            throw ValidationException::withMessages([
                $field => 'Diskon tidak boleh lebih besar dari subtotal.',
            ]);
        }

        return $discountAmount;
    }

}
