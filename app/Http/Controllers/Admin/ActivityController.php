<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Listeners\LogActivity;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Spatie\Activitylog\Models\Activity;

/** A-14: who changed what, and when. Entries are written by App\Listeners\LogActivity. */
class ActivityController extends Controller
{
    public function index(Request $request): View
    {
        // Invalid filters are dropped (with a notice) instead of redirecting a GET page.
        $validator = Validator::make($request->query(), [
            'kategori' => ['nullable', Rule::in(array_keys(LogActivity::CATEGORIES))],
            'oleh' => ['nullable', 'integer', 'exists:users,id'],
            'pesanan' => ['nullable', 'string', 'max:20'],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date', 'after_or_equal:dari'],
        ]);
        $filters = $validator->valid();

        $activities = Activity::query()
            ->with('causer:id,name,role', 'subject')
            ->when($filters['kategori'] ?? null, fn ($q, $c) => $q->where('log_name', $c))
            ->when($filters['oleh'] ?? null, fn ($q, $id) => $q->where('causer_type', (new User)->getMorphClass())->where('causer_id', $id))
            ->when($filters['pesanan'] ?? null, fn ($q, $code) => $q->where('properties->order_code', strtoupper(trim($code))))
            ->when($filters['dari'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['sampai'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.activity.index', [
            'activities' => $activities,
            'filters' => $filters,
            'filterInvalid' => $validator->fails(),
            'categories' => LogActivity::CATEGORIES,
            'users' => User::orderBy('role')->orderBy('name')->get(['id', 'name', 'role'])
                ->mapWithKeys(fn (User $u) => [$u->id => $u->name.($u->role === Role::Admin ? ' (admin)' : '')])->all(),
        ]);
    }
}
