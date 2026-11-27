<?php

namespace App\Http\Requests\Outsourcing;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOutsourcingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama_vendor' => ['sometimes', 'string', 'max:255'],
            'lingkup_kerja' => ['sometimes', 'string'],
            'nilai_kontrak' => ['sometimes', 'numeric', 'min:0'],
            'tanggal_mulai' => ['sometimes', 'date'],
            'tanggal_selesai' => ['sometimes', 'date', 'after_or_equal:tanggal_mulai'],
            'status' => ['sometimes', 'in:Active,Completed,Terminated'],
            'persen_selesai' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ];
    }
}
