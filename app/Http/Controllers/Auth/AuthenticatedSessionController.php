<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        // Pull (not read) the intended URL so it never leaks into a later login.
        $intended = $request->session()->pull('url.intended');

        if (is_string($intended) && ! $this->isOtherRoleArea($intended, $user->isAdmin())) {
            return redirect()->to($intended);
        }

        return redirect($user->homeUrl());
    }

    /**
     * Whether the URL is under the other role's area (/pembeli for an admin,
     * /admin for a buyer), where the user would only get a 403.
     */
    private function isOtherRoleArea(string $url, bool $isAdmin): bool
    {
        $path = '/'.ltrim((string) parse_url($url, PHP_URL_PATH), '/');
        $area = $isAdmin ? '/pembeli' : '/admin';

        return $path === $area || str_starts_with($path, $area.'/');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Anda sudah keluar.');
    }
}
