<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\StoreCustomerAddressRequest;
use App\Http\Requests\Customer\UpdateCustomerAddressRequest;
use App\Models\CustomerAddress;
use App\Services\CustomerAddressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomerAddressController extends Controller
{
    public function __construct(
        protected CustomerAddressService $addressService
    ) {}

    public function store(StoreCustomerAddressRequest $request): RedirectResponse
    {
        $this->addressService->createAddress($request->user(), $request->validated());

        return redirect()->route('customer.addresses')->with('success', 'Delivery address saved to your address book.');
    }

    public function update(UpdateCustomerAddressRequest $request, CustomerAddress $address): RedirectResponse
    {
        $this->addressService->updateAddress($request->user(), $address, $request->validated());

        return redirect()->route('customer.addresses')->with('success', 'Delivery address updated.');
    }

    public function setDefault(Request $request, CustomerAddress $address): RedirectResponse
    {
        $this->addressService->setDefault($request->user(), $address);

        return redirect()->route('customer.addresses')->with('success', 'Default delivery address updated.');
    }

    public function destroy(Request $request, CustomerAddress $address): RedirectResponse
    {
        $this->addressService->deleteAddress($request->user(), $address);

        return redirect()->route('customer.addresses')->with('success', 'Saved delivery address deleted.');
    }
}
