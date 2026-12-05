<?php

namespace App\View\Components;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Component;
use Illuminate\View\View;

/**
 * The app sidebar: the signed-in user's menu from config/navigation.php,
 * keeping only items whose route already exists.
 */
class Sidebar extends Component
{
    /** @var list<array{label: string, url: string, icon: string, active: bool, badge: ?int}> */
    public array $items;

    public function __construct(public ?User $user = null)
    {
        $this->user ??= auth()->user();
        $this->items = $this->user ? self::itemsFor($this->user) : [];
    }

    /**
     * @return list<array{label: string, url: string, icon: string, active: bool, badge: ?int}>
     */
    public static function itemsFor(User $user): array
    {
        return collect(config('navigation.'.$user->role->value, []))
            ->filter(fn (array $item) => Route::has($item['route']))
            ->map(fn (array $item) => [
                'label' => $item['label'],
                'url' => route($item['route']),
                'icon' => $item['icon'] ?? 'circle',
                'active' => request()->routeIs(...(array) ($item['active'] ?? $item['route'])),
                'badge' => isset($item['badge']) ? app($item['badge'])() : null,
            ])
            ->values()
            ->all();
    }

    public function render(): View
    {
        return view('components.sidebar');
    }
}
