<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainRuleException;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\CustomerService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request, CustomerService $customers): View
    {
        $user = $request->user();

        return view('profile.edit', [
            'user' => $user,
            'customer' => $user->customer,
            'regencies' => Settings::regencies(),
            'canDeleteAccount' => $user->isBuyer() && $customers->canDeleteBuyerAccount($user),
        ]);
    }

    /**
     * Update the account and, for a buyer, the customer profile (one transaction).
     */
    public function update(ProfileUpdateRequest $request, CustomerService $customers): RedirectResponse
    {
        $customers->updateProfile($request->user(), $request->account(), $request->profile());

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request, CustomerService $customers): RedirectResponse
    {
        // The owner's admin account is the only one; deleting it would lock them out.
        abort_if($request->user()->isAdmin(), 403);

        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        // Log out first: logging out a deleted user would save it again (remember token).
        Auth::logout();

        try {
            $customers->deleteBuyerAccount($user);
        } catch (DomainRuleException $e) {
            Auth::login($user);

            return Redirect::route('profile.edit')->with('error', $e->getMessage());
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/')->with('success', 'Akun Anda sudah dihapus.');
    }
}
