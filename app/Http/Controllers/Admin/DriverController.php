<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DriverRequest;
use App\Models\Driver;
use App\Services\DriverService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A-07: drivers. Delete-or-deactivate lives in DriverService. */
class DriverController extends Controller
{
    public function __construct(private DriverService $drivers) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');

        $drivers = Driver::query()
            ->withExists(['shipments as on_delivery' => fn ($q) => $q->active()])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('phone', 'like', '%'.$search.'%')
                ->orWhere('license_number', 'like', '%'.$search.'%')))
            ->when($status === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($status === 'nonaktif', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.drivers.index', compact('drivers', 'search', 'status'));
    }

    public function create(): View
    {
        return view('admin.drivers.create', ['driver' => new Driver(['is_active' => true])]);
    }

    public function store(DriverRequest $request): RedirectResponse
    {
        $driver = $this->drivers->create($request->validated());

        return redirect()->route('admin.drivers.index')
            ->with('success', "Pengemudi {$driver->name} ditambahkan.");
    }

    public function edit(Driver $driver): View
    {
        return view('admin.drivers.edit', [
            'driver' => $driver,
            'deletable' => $this->drivers->isDeletable($driver),
        ]);
    }

    public function update(DriverRequest $request, Driver $driver): RedirectResponse
    {
        $this->drivers->update($driver, $request->validated());

        return redirect()->route('admin.drivers.index')
            ->with('success', "Data pengemudi {$driver->name} disimpan.");
    }

    public function destroy(Driver $driver): RedirectResponse
    {
        $deleted = $this->drivers->delete($driver);

        return redirect()->route('admin.drivers.index')->with(
            $deleted ? 'success' : 'info',
            $deleted
                ? "Pengemudi {$driver->name} dihapus."
                : "Pengemudi {$driver->name} sudah pernah mengirim, jadi dinonaktifkan, bukan dihapus.",
        );
    }
}
