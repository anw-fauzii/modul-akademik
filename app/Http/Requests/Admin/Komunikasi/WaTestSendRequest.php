<?php

namespace App\Http\Requests\Admin\Komunikasi;

use App\Models\Admin\DataMaster\Sekolah;
use App\Support\Sqid;
use App\Support\WaPhoneNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WaTestSendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $rawScope = trim((string) $this->input('scope', ''));
        $decodedSekolahId = null;

        if ($rawScope !== '' && $rawScope !== 'global') {
            $decodedSekolahId = ctype_digit($rawScope) && (int) $rawScope > 0
                ? (int) $rawScope
                : Sqid::decodeFor(Sekolah::class, $rawScope);
        }

        $rawPhone = trim((string) $this->input('phone', ''));

        $this->merge([
            'sekolah_id' => $decodedSekolahId,
            'scope_mode' => $rawScope === 'global' || $rawScope === '' ? 'global' : 'unit',
            'phone' => WaPhoneNormalizer::normalize($rawPhone) ?? $rawPhone,
            'message' => trim((string) $this->input('message', '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'scope_mode' => ['required', Rule::in(['global', 'unit'])],
            'sekolah_id' => ['nullable', 'integer', Rule::exists('akademik_master_sekolah', 'id')],
            'phone' => [
                'required',
                'string',
                static function (string $attribute, mixed $value, \Closure $fail): void {
                    if (WaPhoneNormalizer::normalize((string) $value) === null) {
                        $fail('Nomor WhatsApp tidak valid. Gunakan format Indonesia, misal 081234567890 atau 6281234567890.');
                    }
                },
            ],
            'message' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }
}

