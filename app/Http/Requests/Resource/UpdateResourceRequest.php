<?php

namespace App\Http\Requests\Resource;

use Illuminate\Foundation\Http\FormRequest;

class UpdateResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'task_id' => ['sometimes', 'integer', 'exists:project_tasks,id'],
            'nama_resource' => ['sometimes', 'string', 'max:255'],
            'tipe' => ['sometimes', 'in:Human,Material,Equipment'],
            'jumlah' => ['sometimes', 'numeric', 'min:0'],
            'satuan' => ['sometimes', 'string', 'max:50'],
            'biaya_satuan' => ['sometimes', 'numeric', 'min:0'],
        ];
    }
}
