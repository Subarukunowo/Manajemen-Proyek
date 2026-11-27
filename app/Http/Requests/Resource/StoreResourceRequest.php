<?php

namespace App\Http\Requests\Resource;

use Illuminate\Foundation\Http\FormRequest;

class StoreResourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'task_id' => ['required', 'integer', 'exists:project_tasks,id'],
            'nama_resource' => ['required', 'string', 'max:255'],
            'tipe' => ['required', 'in:Human,Material,Equipment'],
            'jumlah' => ['required', 'numeric', 'min:0'],
            'satuan' => ['required', 'string', 'max:50'],
            'biaya_satuan' => ['required', 'numeric', 'min:0'],
        ];
    }
}
