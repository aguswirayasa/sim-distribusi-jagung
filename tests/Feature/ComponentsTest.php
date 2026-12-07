<?php

use App\Enums\Role;
use App\Models\User;
use App\View\Components\Sidebar;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ViewErrorBag;

it('hides the component gallery outside the local environment', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get('/_components')
        ->assertNotFound();
});

it('renders every component in the gallery view', function () {
    $this->actingAs(User::factory()->admin()->create());
    view()->share('errors', new ViewErrorBag);

    $html = (string) $this->view('dev.components');

    expect($html)
        ->toContain('btn-primary', 'btn-secondary', 'btn-ghost', 'btn-danger')
        ->toContain('chip-neutral', 'chip-attention', 'chip-success', 'chip-active', 'chip-danger')
        ->toContain('class="label"', 'Plat nomor sudah dipakai kendaraan lain.', 'aria-invalid="true"')
        ->toContain('data-table', 'aria-current="step"', 'role="dialog"', 'Belum ada pengiriman')
        ->toContain('Kendaraan DR 0000 XX berhasil disimpan.', '42.500');
});

it('shows only menu items whose route exists', function () {
    $this->actingAs($admin = User::factory()->admin()->create());

    // A planned item whose route does not exist yet (every real one exists by M5).
    config(['navigation.admin' => [...config('navigation.admin'), ['label' => 'Fitur nanti', 'route' => 'admin.future.index', 'icon' => 'circle']]]);

    $labels = fn () => collect(Sidebar::itemsFor($admin))->pluck('label')->all();
    $expected = fn () => collect(config('navigation.admin'))->filter(fn ($item) => Route::has($item['route']))->pluck('label')->all();

    expect(Route::has('admin.future.index'))->toBeFalse()
        ->and($labels())->toBe($expected())
        ->and($labels())->toContain('Dasbor', 'Laporan')
        ->and($labels())->not->toContain('Fitur nanti');

    Route::middleware('web')->get('/admin/fitur-nanti', fn () => 'ok')->name('admin.future.index');
    Route::getRoutes()->refreshNameLookups();

    expect($labels())->toContain('Fitur nanti')->and($labels())->toBe($expected());
});

it('gives each role its own menu and marks the current page active', function () {
    $buyer = User::factory()->create();

    $this->actingAs($buyer)->get(route('buyer.dashboard'))
        ->assertOk()
        ->assertSee('aria-current="page"', false)
        ->assertSee('Keluar');

    $items = config('navigation.'.Role::Pembeli->value);
    expect(collect($items)->pluck('route'))->each->toStartWith('buyer.');
    expect(collect(config('navigation.admin'))->pluck('route'))->each->toStartWith('admin.');
});

it('every navigation icon exists in the Lucide set', function () {
    $icons = collect(config('navigation'))->flatten(1)->pluck('icon')->unique();

    foreach ($icons as $icon) {
        expect(Blade::render("<x-lucide-{$icon} />"))->toContain('<svg');
    }
});

it('renders a chip from an enum or from a label and class', function () {
    expect(Blade::render('<x-chip :status="$r" />', ['r' => Role::Admin]))
        ->toContain('chip-success')->toContain('Admin');

    expect(Blade::render('<x-chip label="DATA DEMO" chip="attention" />'))
        ->toContain('class="chip-attention"')->toContain('DATA DEMO');
});

it('renders session flash messages in the layout', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->withSession(['success' => 'Data tersimpan.'])
        ->get(route('admin.dashboard'))
        ->assertSee('Data tersimpan.');
});

it('renders login and register with the brand mark', function (string $url) {
    $this->get($url)->assertOk()->assertSee('UD Prasetya')->assertSee('Distribusi jagung');
})->with(['/login', '/register']);
