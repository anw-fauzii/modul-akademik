@php
    $isEdit = isset($angkatan);
    $val = fn (string $field, mixed $default = null) => session()->hasOldInput($field)
        ? old($field)
        : ($isEdit ? $angkatan->$field : $default);

    $sekolahOptions = $sekolahOptions ?? collect();
    $selectedSekolahId = (string) $val('akademik_master_sekolah_id', $activeSekolahId ?? '');
    if ($selectedSekolahId === '' && $sekolahOptions->count() === 1) {
        $selectedSekolahId = (string) $sekolahOptions->first()?->id;
    }
    $tahunDefault = $val('tahun_masuk', $defaultTahunMasuk ?? (int) date('Y'));
@endphp

<div class="row">
    <div class="col-md-6">
        <div class="position-relative form-group">
            <label for="akademik_master_sekolah_id" class="font-weight-bold">
                Unit Sekolah <span class="text-danger">*</span>
            </label>
            <select name="akademik_master_sekolah_id" id="akademik_master_sekolah_id"
                class="form-control @error('akademik_master_sekolah_id') is-invalid @enderror" required>
                <option value="">-- Pilih Unit Sekolah --</option>
                @foreach ($sekolahOptions as $sekolahItem)
                    <option value="{{ $sekolahItem->id }}"
                        data-unit-code="{{ strtoupper((string) ($sekolahItem->kode_unit ?: $sekolahItem->jenjang_kelas)) }}"
                        data-jenjang="{{ strtoupper((string) $sekolahItem->jenjang_kelas) }}"
                        @selected($selectedSekolahId === (string) $sekolahItem->id)>
                        {{ $sekolahItem->display_label }}
                    </option>
                @endforeach
            </select>
            @error('akademik_master_sekolah_id')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="col-md-6">
        <div class="position-relative form-group">
            <label for="tahun_masuk" class="font-weight-bold">
                Tahun Masuk <span class="text-danger">*</span>
            </label>
            <input name="tahun_masuk" id="tahun_masuk" type="number" min="1990" max="2100"
                class="form-control @error('tahun_masuk') is-invalid @enderror"
                value="{{ $tahunDefault }}" placeholder="Contoh: 2025" required>
            @error('tahun_masuk')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="col-md-4">
        <div class="position-relative form-group">
            <label for="kode_angkatan" class="font-weight-bold">Kode Angkatan</label>
            <input name="kode_angkatan" id="kode_angkatan" type="text" maxlength="30"
                class="form-control @error('kode_angkatan') is-invalid @enderror"
                value="{{ $val('kode_angkatan') }}" placeholder="Contoh: SDIT-2025">
            <small class="form-text text-muted">Kosongkan bila ingin dibuat otomatis dari kode unit &amp; tahun.</small>
            @error('kode_angkatan')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="col-md-5">
        <div class="position-relative form-group">
            <label for="nama_angkatan" class="font-weight-bold">
                Nama Angkatan <span class="text-danger">*</span>
            </label>
            <input name="nama_angkatan" id="nama_angkatan" type="text" maxlength="100"
                class="form-control @error('nama_angkatan') is-invalid @enderror"
                value="{{ $val('nama_angkatan', 'Angkatan '.$tahunDefault) }}" placeholder="Contoh: Angkatan XVI (2025)" required>
            @error('nama_angkatan')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="col-md-3">
        <div class="position-relative form-group">
            <label for="status" class="font-weight-bold">Status <span class="text-danger">*</span></label>
            <select name="status" id="status" class="form-control @error('status') is-invalid @enderror" required>
                <option value="1" @selected((string) $val('status', '1') === '1' || $val('status') === true)>Aktif</option>
                <option value="0" @selected((string) $val('status') === '0' || $val('status') === false)>Arsip / Nonaktif</option>
            </select>
            @error('status')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">{{ $message }}</div>
            @enderror
        </div>
    </div>

    <div class="col-md-12">
        <div class="position-relative form-group">
            <label for="keterangan" class="font-weight-bold">Keterangan</label>
            <textarea name="keterangan" id="keterangan" rows="2" maxlength="1000"
                class="form-control @error('keterangan') is-invalid @enderror"
                placeholder="Catatan tambahan (opsional)">{{ $val('keterangan') }}</textarea>
            @error('keterangan')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">{{ $message }}</div>
            @enderror
        </div>
    </div>
</div>

<div class="form-group mt-2 mb-0">
    <button type="submit" class="btn btn-xl text-white shadow-sm font-weight-bold px-4" id="submitBtn"
        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px; border: none;">
        <i class="fa fa-save mr-1"></i> Simpan Data Angkatan
    </button>
</div>

@if (! $isEdit)
    @push('js')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const sekolahSelect = document.getElementById('akademik_master_sekolah_id');
                const tahunInput = document.getElementById('tahun_masuk');
                const kodeInput = document.getElementById('kode_angkatan');
                const namaInput = document.getElementById('nama_angkatan');

                const applySuggestions = (forceNama) => {
                    const tahun = parseInt(tahunInput?.value || '', 10);
                    if (!tahun || tahun < 1990) {
                        return;
                    }
                    const opt = sekolahSelect?.options[sekolahSelect.selectedIndex];
                    const unitCode = opt?.getAttribute('data-unit-code') || '';

                    if (kodeInput && (!kodeInput.dataset.touched || kodeInput.value.trim() === '')) {
                        kodeInput.value = unitCode ? `${unitCode}-${tahun}` : String(tahun);
                    }
                    if (namaInput && (forceNama || !namaInput.dataset.touched || namaInput.value.trim() === '')) {
                        namaInput.value = `Angkatan ${tahun}`;
                    }
                };

                [kodeInput, namaInput].forEach((el) => {
                    el?.addEventListener('input', () => {
                        el.dataset.touched = '1';
                    });
                });

                sekolahSelect?.addEventListener('change', () => applySuggestions(false));
                tahunInput?.addEventListener('input', () => applySuggestions(false));
                applySuggestions(false);
            });
        </script>
    @endpush
@endif

