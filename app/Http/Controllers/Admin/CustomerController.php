<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CustomerRequest;
use App\Models\Customer;
use App\Services\CustomerService;
use App\Services\PaymentService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A-02: customer master data. Rules (delete guard, account link) live in CustomerService. */
class CustomerController extends Controller
{
    public function __construct(private CustomerService $customers) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $customers = Customer::query()
            ->withCount('orders')
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
                $query->where(fn ($q) => $q
                    ->where('name', 'like', $like)
                    ->orWhere('business_name', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('regency', 'like', $like));
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', compact('customers', 'search'));
    }

    public function create(): View
    {
        return view('admin.customers.create', [
            'customer' => new Customer,
            'regencies' => Settings::regencies(),
        ]);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $customer = $this->customers->create($request->validated());

        return redirect()->route('admin.customers.show', $customer)
            ->with('success', "Pelanggan {$customer->name} ditambahkan.");
    }

    public function show(Customer $customer, PaymentService $payments): View
    {
        $customer->load('user');

        $orders = $customer->orders()
            ->latest('id')
            ->paginate(10);

        return view('admin.customers.show', [
            'customer' => $customer,
            'orders' => $orders,
            'canDelete' => $this->customers->canDelete($customer),
            'balance' => $payments->outstandingTotal($customer),
            'unpaidOrders' => PaymentService::receivables()->where('orders.customer_id', $customer->id)->count(),
        ]);
    }

    public function edit(Customer $customer): View
    {
        return view('admin.customers.edit', [
            'customer' => $customer,
            'regencies' => self::regencyOptions($customer),
        ]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $this->customers->update($customer, $request->validated());

        return redirect()->route('admin.customers.show', $customer)
            ->with('success', 'Data pelanggan disimpan.');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        try {
            $this->customers->delete($customer);
        } catch (DomainRuleException $e) {
            return redirect()->route('admin.customers.show', $customer)->with('error', $e->getMessage());
        }

        return redirect()->route('admin.customers.index')
            ->with('success', "Pelanggan {$customer->name} dihapus.");
    }

    /** @return list<string> Settings regencies, plus the customer's own if it was removed since. */
    private static function regencyOptions(Customer $customer): array
    {
        $regencies = Settings::regencies();

        if ($customer->regency && ! in_array($customer->regency, $regencies, true)) {
            $regencies[] = $customer->regency;
        }

        return $regencies;
    }
}
