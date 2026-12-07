<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Services\CustomerService;
use App\Support\Settings;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View
    {
        return view('auth.register', [
            'regencies' => Settings::regencies(),
        ]);
    }

    /**
     * BB-04: create the buyer account and its customer profile, then log in.
     */
    public function store(RegisterRequest $request, CustomerService $customers): RedirectResponse
    {
        $user = $customers->registerBuyer($request->account(), $request->profile());

        event(new Registered($user));

        Auth::login($user);

        return redirect($user->homeUrl())->with('success', 'Akun pembeli Anda sudah dibuat. Buat pesanan pertama dari tombol Buat pesanan.');
    }
}
