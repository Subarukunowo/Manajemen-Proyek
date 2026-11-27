<?php

namespace App\Http\Requests\Milestone;

use Illuminate\Foundation\Http\FormRequest;

class StoreMilestoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:255'],
            'tanggal_target' => ['required', 'date'],
            'tanggal_aktual' => ['nullable', 'date'],
            'status' => ['sometimes', 'in:Pending,Achieved,Delayed'],
        ];
    }
}
