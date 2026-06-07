<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['nullable', 'string', 'max:255'],
            'payment_method' => ['required', 'in:cash,transfer,qris'],
            'discount_type' => ['nullable', 'in:nominal,percent'],
            'discount_value' => ['nullable', 'integer', 'min:0'],
            'products' => ['required', 'array', 'min:1'],
            'products.*.product_id' => ['required', 'exists:products,id'],
            'products.*.qty' => ['required', 'integer', 'min:1'],
            'products.*.discount_type' => ['nullable', 'in:nominal,percent'],
            'products.*.discount_value' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ((int) $this->discount_value > 0 && ! $this->discount_type) {
                $validator->errors()->add('discount_type', 'Tipe diskon wajib diisi jika nilai diskon lebih dari 0.');
            }

            if ($this->discount_type === 'percent' && (int) $this->discount_value > 100) {
                $validator->errors()->add('discount_value', 'Diskon persen tidak boleh lebih dari 100.');
            }

            foreach ($this->input('products', []) as $index => $product) {
                if ((int) ($product['discount_value'] ?? 0) > 0 && ! ($product['discount_type'] ?? null)) {
                    $validator->errors()->add("products.$index.discount_type", 'Tipe diskon item wajib diisi jika nilai diskon lebih dari 0.');
                }

                if (($product['discount_type'] ?? null) === 'percent' && (int) ($product['discount_value'] ?? 0) > 100) {
                    $validator->errors()->add("products.$index.discount_value", 'Diskon item persen tidak boleh lebih dari 100.');
                }
            }
        });
    }
}
