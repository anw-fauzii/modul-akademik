<?php

namespace App\Http\Requests\Admin\DataMaster;

use App\Models\Admin\DataMaster\Sekolah;
use App\Models\User;
use App\Support\Sqid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

class UnitScopeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'sekolah_ids' => ['nullable', 'array'],
            'sekolah_ids.*' => ['integer', 'exists:akademik_master_sekolah,id'],
            'default_sekolah_id' => ['nullable', 'integer', 'exists:akademik_master_sekolah,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Pengguna wajib dipilih.',
            'user_id.exists' => 'Pengguna yang dipilih tidak ditemukan.',
            'sekolah_ids.*.exists' => 'Unit sekolah yang dipilih tidak valid.',
            'default_sekolah_id.exists' => 'Unit sekolah default tidak valid.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $rawIds = $this->input('sekolah_ids', []);
        $cleanIds = [];
        if (is_array($rawIds)) {
            foreach ($rawIds as $rawId) {
                $decoded = $this->decodeId($rawId, Sekolah::class);
                if ($decoded !== null) {
                    $cleanIds[] = $decoded;
                }
            }
        }
        $cleanIds = array_values(array_unique($cleanIds));

        $cleanDefault = $this->decodeId($this->input('default_sekolah_id'), Sekolah::class);
        $cleanUserId = $this->decodeId($this->input('user_id'), User::class);

        $this->merge([
            'user_id' => $cleanUserId ?? $this->input('user_id'),
            'sekolah_ids' => $cleanIds,
            'default_sekolah_id' => $cleanDefault,
        ]);
    }

    /**
     * @param  class-string<Model>  $modelClass
     */
    private function decodeId(mixed $value, string $modelClass): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            $intVal = (int) $trimmed;

            return $intVal > 0 ? $intVal : null;
        }

        return Sqid::decodeFor($modelClass, $trimmed);
    }
}
