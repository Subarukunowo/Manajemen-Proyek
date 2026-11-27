<?php

namespace App\Http\Requests\Outsourcing;

use Illuminate\Foundation\Http\FormRequest;

class StoreOutsourcingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_vendor' => ['required', 'string', 'max:255'],
            'lingkup_kerja' => ['required', 'string'],
            'nilai_kontrak' => ['required', 'numeric', 'min:0'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['sometimes', 'in:Active,Completed,Terminated'],
            'persen_selesai' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ];
    }
}
