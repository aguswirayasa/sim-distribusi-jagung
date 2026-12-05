<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingsRequest;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** A-13: business profile, bank accounts, regencies, low-stock threshold, offer validity. */
class SettingController extends Controller
{
    public function index(): View
    {
        return view('admin.settings.index', ['settings' => Settings::all()]);
    }

    public function update(SettingsRequest $request): RedirectResponse
    {
        $values = $request->safe()->only(array_keys(Settings::DEFAULTS));
        // Cleared optional fields are stored as '' so the profile keeps its string type.
        $values['business_profile'] = array_map(fn ($v) => $v ?? '', $values['business_profile']);

        DB::transaction(fn () => Settings::setMany($values));

        return redirect()->route('admin.settings.index')->with('success', 'Pengaturan disimpan.');
    }
}
