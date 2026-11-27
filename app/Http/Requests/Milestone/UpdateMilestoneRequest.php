<?php

namespace App\Http\Requests\Milestone;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'string', 'max:255'],
            'tanggal_target' => ['sometimes', 'date'],
            'tanggal_aktual' => ['nullable', 'date'],
            'status' => ['sometimes', 'in:Pending,Achieved,Delayed'],
        ];
    }
}
