<?php

namespace App\Http\Requests\Member;

use Illuminate\Foundation\Http\FormRequest;

class UpdateMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'peran' => ['required', 'string', 'max:50'],
            'tanggal_bergabung' => ['nullable', 'date'],
        ];
    }
}
