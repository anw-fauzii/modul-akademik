<?php

namespace App\Http\Controllers;

use App\Models\Admin\DataMaster\Sekolah;
use App\Services\Admin\UnitScopeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class UnitContextController extends Controller
{
    public function __construct(
        private readonly UnitScopeService $unitScopeService
    ) {
        $this->middleware('auth');
        $this->middleware('role:super admin|admin unit');
    }

    /**
     * Mengubah konteks unit/sekolah aktif di session untuk Super Admin maupun Admin Unit.
     */
    public function switch(Request $request): RedirectResponse
    {
        $user = $request->user();
        $rawTarget = $request->input('sekolah_id');

        $selected = $this->unitScopeService->switchActiveSekolah($user, $rawTarget);

        $message = $selected instanceof Sekolah
            ? "Konteks unit aktif beralih ke {$selected->display_label}."
            : 'Konteks unit aktif beralih ke Semua Unit (Yayasan).';

        return back()->with('success', $message);
    }
}

