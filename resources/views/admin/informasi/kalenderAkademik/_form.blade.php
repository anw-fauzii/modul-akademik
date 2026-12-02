@php
    $isEdit = isset($kalenderAkademik);
    $val = fn (string $field, mixed $default = null) => session()->hasOldInput($field)
        ? old($field)
        : ($isEdit ? $kalenderAkademik->$field : $default);

    $availableUnits = $unitOptions ?? \App\Models\Admin\Informasi\KalenderAkademik::UNIT_OPTIONS;
    $sekolahOptions = $sekolahOptions ?? collect();
    $canCreateGlobalUnit = $canCreateGlobalUnit ?? true;
    $activeTahunAjaranId = collect($tahunAjaran ?? [])->firstWhere('is_active', true)?->id;
    $selectedTahunAjaran = $val('akademik_master_tahun_ajaran_id', $activeTahunAjaranId);
    $selectedUnit = $val('unit', $canCreateGlobalUnit ? 'Semua Unit' : '');
    $selectedSekolahId = (string) $val('akademik_master_sekolah_id', $activeSekolahId ?? '');
    if ($selectedSekolahId === '' && $sekolahOptions->count() === 1 && ! $canCreateGlobalUnit) {
        $selectedSekolahId = (string) $sekolahOptions->first()?->id;
    }

    $defaultDate = isset($prefillTanggal) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $prefillTanggal) === 1
        ? (string) $prefillTanggal
        : '';

    $rawMulai = $val('tanggal_mulai', $defaultDate);
    $formattedMulai = $rawMulai instanceof \Carbon\CarbonInterface
        ? $rawMulai->format('Y-m-d')
        : (string) ($rawMulai ?? '');

    $rawSelesai = $val('tanggal_selesai', $defaultDate);
    $formattedSelesai = $rawSelesai instanceof \Carbon\CarbonInterface
        ? $rawSelesai->format('Y-m-d')
        : (string) ($rawSelesai ?? '');

    $rawJam = trim((string) ($val('jam') ?? ''));
    $formattedJam = preg_match('/^(\d{2}:\d{2})/', $rawJam, $matches) === 1
        ? $matches[1]
        : $rawJam;

    $selectedKategori = (string) $val('kategori', \App\Models\Admin\Informasi\KalenderAkademik::KATEGORI_KEGIATAN);
    $isHariLibur = (bool) $val(
        'is_hari_libur',
        \App\Models\Admin\Informasi\KalenderAkademik::KATEGORI_META[$selectedKategori]['default_libur'] ?? false
    );
@endphp

<div class="row">
    <!-- Tahun Ajaran -->
    <div class="col-md-{{ $sekolahOptions->isNotEmpty() ? '4' : '6' }}">
        <div class="position-relative form-group">
            <label for="akademik_master_tahun_ajaran_id" class="font-weight-bold">
                Tahun Ajaran <span class="text-danger">*</span>
            </label>
            <select name="akademik_master_tahun_ajaran_id" id="akademik_master_tahun_ajaran_id"
                class="form-control @error('akademik_master_tahun_ajaran_id') is-invalid @enderror" required>
                <option value="">-- Pilih Tahun Ajaran --</option>
                @foreach ($tahunAjaran as $ta)
                    <option value="{{ $ta->id }}" @selected((string) $selectedTahunAjaran === (string) $ta->id)>
                        {{ $ta->full_label }}{{ $ta->is_active ? ' (Aktif)' : '' }}
                    </option>
                @endforeach
            </select>
            @error('akademik_master_tahun_ajaran_id')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>

    @if ($sekolahOptions->isNotEmpty())
        <!-- Sekolah -->
        <div class="col-md-4">
            <div class="position-relative form-group">
                <label for="akademik_master_sekolah_id" class="font-weight-bold">
                    Unit Sekolah @if (! $canCreateGlobalUnit) <span class="text-danger">*</span> @endif
                </label>
                <select name="akademik_master_sekolah_id" id="akademik_master_sekolah_id"
                    onchange="var opt=this.options[this.selectedIndex];var j=opt?opt.getAttribute('data-jenjang'):'';var el=document.getElementById('unit');if(el){el.value=j||'';}"
                    class="form-control @error('akademik_master_sekolah_id') is-invalid @enderror"
                    @required(! $canCreateGlobalUnit)>
                    @if ($canCreateGlobalUnit)
                        <option value="" data-jenjang="Semua Unit">-- Global Yayasan (Semua Unit) --</option>
                    @else
                        <option value="">-- Pilih Unit Sekolah --</option>
                    @endif
                    @foreach ($sekolahOptions as $sekolahItem)
                        <option value="{{ $sekolahItem->id }}"
                            data-jenjang="{{ strtoupper((string) $sekolahItem->jenjang_kelas) }}"
                            @selected($selectedSekolahId === (string) $sekolahItem->id)>
                            {{ $sekolahItem->display_label }}
                        </option>
                    @endforeach
                </select>
                @error('akademik_master_sekolah_id')
                    <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                        {{ $message }}
                    </div>
                @enderror
            </div>
        </div>
    @endif

    <!-- Unit -->
    <div class="col-md-{{ $sekolahOptions->isNotEmpty() ? '4' : '6' }}">
        <div class="position-relative form-group">
            <label for="unit" class="font-weight-bold">
                Unit / Jenjang <span class="text-danger">*</span>
            </label>
            <select name="unit" id="unit" class="form-control @error('unit') is-invalid @enderror" required>
                <option value="">-- Pilih Unit --</option>
                @foreach ($availableUnits as $unit)
                    <option value="{{ $unit }}" @selected((string) $selectedUnit === $unit)>{{ $unit }}</option>
                @endforeach
                @if ($selectedUnit && ! in_array($selectedUnit, $availableUnits, true))
                    <option value="{{ $selectedUnit }}" selected>{{ $selectedUnit }}</option>
                @endif
            </select>
            @error('unit')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>
</div>

<div class="row">
    <!-- Judul -->
    <div class="col-md-7">
        <div class="position-relative form-group">
            <label for="judul" class="font-weight-bold">
                Judul Kegiatan / Hari Libur <span class="text-danger">*</span>
            </label>
            <input name="judul" id="judul" type="text"
                placeholder="Contoh: Sumatif Tengah Semester (STS) / Rapat Wali Murid / Libur Semester"
                value="{{ $val('judul') }}"
                class="form-control @error('judul') is-invalid @enderror" required>
            @error('judul')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>

    <!-- Kategori -->
    <div class="col-md-5">
        <div class="position-relative form-group">
            <label for="kategori" class="font-weight-bold">
                Kategori <span class="text-danger">*</span>
            </label>
            <select name="kategori" id="kategori" class="form-control @error('kategori') is-invalid @enderror" required>
                @foreach ($kategoriOptions as $kode => $label)
                    <option value="{{ $kode }}"
                        data-default-libur="{{ ($kategoriMeta[$kode]['default_libur'] ?? false) ? '1' : '0' }}"
                        @selected($selectedKategori === $kode)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
            @error('kategori')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>
</div>

<div class="row">
    <!-- Tanggal Mulai -->
    <div class="col-md-3">
        <div class="position-relative form-group">
            <label for="tanggal_mulai" class="font-weight-bold">
                Tanggal Mulai <span class="text-danger">*</span>
            </label>
            <input name="tanggal_mulai" id="tanggal_mulai" type="date"
                value="{{ $formattedMulai }}"
                class="form-control @error('tanggal_mulai') is-invalid @enderror" required>
            @error('tanggal_mulai')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>

    <!-- Tanggal Selesai -->
    <div class="col-md-3">
        <div class="position-relative form-group">
            <label for="tanggal_selesai" class="font-weight-bold">
                Tanggal Selesai <span class="text-danger">*</span>
            </label>
            <input name="tanggal_selesai" id="tanggal_selesai" type="date"
                value="{{ $formattedSelesai }}"
                class="form-control @error('tanggal_selesai') is-invalid @enderror" required>
            <small class="form-text text-muted">Samakan untuk acara 1 hari.</small>
            @error('tanggal_selesai')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>

    <!-- Jam Opsional -->
    <div class="col-md-2">
        <div class="position-relative form-group">
            <label for="jam" class="font-weight-bold">Jam (Opsional)</label>
            <x-time24-input name="jam" id="jam" :value="$formattedJam" />
            <small class="form-text text-muted">Kosongkan bila seharian.</small>
            @error('jam')
                <div class="invalid-feedback d-block" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>

    <!-- Status Hari Libur -->
    <div class="col-md-4 d-flex align-items-center">
        <div class="p-3 rounded border w-100" style="background: #fff5f5; border-color: #fecaca !important;">
            <input type="hidden" name="is_hari_libur" value="0">
            <div class="custom-control custom-checkbox">
                <input type="checkbox" class="custom-control-input" id="is_hari_libur" name="is_hari_libur" value="1"
                    @checked($isHariLibur)>
                <label class="custom-control-label font-weight-bold text-danger" for="is_hari_libur">
                    Tandai sebagai Hari Libur
                </label>
            </div>
            <small class="d-block text-muted mt-1" style="line-height: 1.35;">
                Hari efektif pada rekap Presensi Siswa akan otomatis dikurangi.
            </small>
        </div>
    </div>
</div>

<div class="row mt-1">
    <div class="col-md-12">
        <div class="position-relative form-group">
            <label for="keterangan" class="font-weight-bold">Keterangan Tambahan</label>
            <textarea name="keterangan" id="keterangan" rows="3"
                placeholder="Catatan pelaksanaan kegiatan, tempat, atau keterangan hari libur (opsional)"
                class="form-control @error('keterangan') is-invalid @enderror">{{ $val('keterangan') }}</textarea>
            @error('keterangan')
                <div class="invalid-feedback" style="font-style: italic; font-size: 0.75rem;">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>
</div>

<div class="d-flex justify-content-end align-items-center mt-3" style="gap: 0.5rem;">
    <a href="{{ route('kalender-akademik.index') }}" class="btn btn-light border" style="border-radius: 8px;">
        Batal
    </a>
    <button type="submit" class="btn text-white shadow-sm px-4 font-weight-bold"
        style="background: linear-gradient(135deg, #ea580c 0%, #d97706 100%) !important; border-radius: 8px;">
        <i class="fa fa-save mr-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Agenda' }}
    </button>
</div>

@push('js')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const katSelect = document.getElementById('kategori');
            const liburCheckbox = document.getElementById('is_hari_libur');
            const startInput = document.getElementById('tanggal_mulai');
            const endInput = document.getElementById('tanggal_selesai');

            if (katSelect && liburCheckbox) {
                katSelect.addEventListener('change', function () {
                    const opt = this.options[this.selectedIndex];
                    if (opt) {
                        liburCheckbox.checked = opt.getAttribute('data-default-libur') === '1';
                    }
                });
            }

            if (startInput && endInput) {
                startInput.addEventListener('change', function () {
                    if (this.value && (!endInput.value || endInput.value < this.value)) {
                        endInput.value = this.value;
                    }
                });
            }
        });
    </script>
@endpush

