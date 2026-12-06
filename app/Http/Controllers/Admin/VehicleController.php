<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\VehicleRequest;
use App\Models\Vehicle;
use App\Services\VehicleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A-06: vehicles. Delete-or-deactivate lives in VehicleService. */
class VehicleController extends Controller
{
    public function __construct(private VehicleService $vehicles) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = $request->query('status');

        $vehicles = Vehicle::query()
            ->withExists(['shipments as on_delivery' => fn ($q) => $q->active()])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('plate_number', 'like', '%'.$search.'%')
                ->orWhere('type', 'like', '%'.$search.'%')))
            ->when($status === 'aktif', fn ($q) => $q->where('is_active', true))
            ->when($status === 'nonaktif', fn ($q) => $q->where('is_active', false))
            ->orderByDesc('is_active')
            ->orderBy('plate_number')
            ->paginate(15)
            ->withQueryString();

        return view('admin.vehicles.index', compact('vehicles', 'search', 'status'));
    }

    public function create(): View
    {
        return view('admin.vehicles.create', ['vehicle' => new Vehicle(['is_active' => true])]);
    }

    public function store(VehicleRequest $request): RedirectResponse
    {
        $vehicle = $this->vehicles->create($request->validated());

        return redirect()->route('admin.vehicles.index')
            ->with('success', "Kendaraan {$vehicle->plate_number} ditambahkan.");
    }

    public function edit(Vehicle $vehicle): View
    {
        return view('admin.vehicles.edit', [
            'vehicle' => $vehicle,
            'deletable' => $this->vehicles->isDeletable($vehicle),
        ]);
    }

    public function update(VehicleRequest $request, Vehicle $vehicle): RedirectResponse
    {
        $this->vehicles->update($vehicle, $request->validated());

        return redirect()->route('admin.vehicles.index')
            ->with('success', "Kendaraan {$vehicle->plate_number} disimpan.");
    }

    public function destroy(Vehicle $vehicle): RedirectResponse
    {
        $deleted = $this->vehicles->delete($vehicle);

        return redirect()->route('admin.vehicles.index')->with(
            $deleted ? 'success' : 'info',
            $deleted
                ? "Kendaraan {$vehicle->plate_number} dihapus."
                : "Kendaraan {$vehicle->plate_number} sudah pernah dipakai mengirim, jadi dinonaktifkan, bukan dihapus.",
        );
    }
}
