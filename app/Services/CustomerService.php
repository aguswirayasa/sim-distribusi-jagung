<?php

namespace App\Services;

use App\Exceptions\DomainRuleException;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Customers (A-02) and buyer accounts (B-01). A registered buyer is a
 * `pembeli` user plus exactly one `customers` row with `user_id` set; this
 * service keeps the two in step, always in one transaction. Customers the
 * admin enters for phone/WhatsApp buyers have `user_id = null`.
 *
 * Rule: a customer that has orders is never deleted (orders.customer_id and
 * orders.created_by are restrictOnDelete), whether the admin or the buyer
 * asks. Methods that refuse throw DomainRuleException with an Indonesian
 * message for the user.
 */
class CustomerService
{
    /**
     * BB-04: create the buyer's account and customer profile together.
     *
     * @param  array{name: string, email: string, password: string}  $account
     * @param  array{phone: string, business_name?: ?string, regency: string, address: string}  $profile
     */
    public function registerBuyer(array $account, array $profile): User
    {
        return DB::transaction(function () use ($account, $profile) {
            // `role` is not fillable and defaults to pembeli (T0.3).
            $user = User::create($account);

            $user->customer()->create([...$profile, 'name' => $user->name]);

            return $user;
        });
    }

    /**
     * Profile page: update the user and, for a buyer, their customer row
     * (created here when a pre-M2 buyer has none yet). The customer name
     * follows the account name.
     *
     * @param  array{name: string, email: string}  $account
     * @param  array<string, mixed>  $profile  empty for an admin
     */
    public function updateProfile(User $user, array $account, array $profile): void
    {
        DB::transaction(function () use ($user, $account, $profile) {
            $user->fill($account);

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();

            if ($user->isBuyer()) {
                Customer::updateOrCreate(['user_id' => $user->id], [...$profile, 'name' => $user->name]);
            }
        });
    }

    /**
     * A buyer deletes their own account (Breeze /profile). Refused when the
     * buyer has orders; otherwise the customer row and the user go together.
     */
    public function deleteBuyerAccount(User $user): void
    {
        DB::transaction(function () use ($user) {
            $customer = Customer::where('user_id', $user->id)->lockForUpdate()->first();

            if ($this->hasOrders($customer, $user)) {
                throw new DomainRuleException(
                    'Akun tidak dapat dihapus karena Anda sudah memiliki pesanan. Riwayat pesanan harus tetap tersimpan; hubungi admin bila perlu menutup akun.'
                );
            }

            $customer?->delete();
            $user->delete();
        });
    }

    /** Whether the buyer may delete their account (for the profile page). */
    public function canDeleteBuyerAccount(User $user): bool
    {
        return ! $this->hasOrders($user->customer, $user);
    }

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Customer
    {
        return DB::transaction(fn () => Customer::create([...$data, 'user_id' => null]));
    }

    /** @param  array<string, mixed>  $data */
    public function update(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data) {
            $customer->update($data);

            // A registered buyer's customer name follows their account name
            // (updateProfile()), so an admin rename must change the account
            // too, or the buyer's next profile save would undo it.
            if ($customer->wasChanged('name') && $customer->user !== null) {
                $customer->user->forceFill(['name' => $customer->name])->save();
            }

            return $customer;
        });
    }

    /**
     * Admin deletes a customer that has no orders. A registered buyer's login
     * is deleted with it, so no account is left without a profile.
     */
    public function delete(Customer $customer): void
    {
        DB::transaction(function () use ($customer) {
            $customer = Customer::whereKey($customer->getKey())->lockForUpdate()->firstOrFail();

            if ($this->hasOrders($customer, $customer->user)) {
                throw new DomainRuleException(
                    "Pelanggan {$customer->name} tidak dapat dihapus karena sudah memiliki pesanan."
                );
            }

            $user = $customer->user;
            $customer->delete();
            $user?->delete();
        });
    }

    public function canDelete(Customer $customer): bool
    {
        return ! $this->hasOrders($customer, $customer->user);
    }

    private function hasOrders(?Customer $customer, ?User $user): bool
    {
        return ($customer !== null && $customer->orders()->exists())
            || ($user !== null && Order::where('created_by', $user->id)->exists());
    }
}
