<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Http\Requests\Shop\AddressRequest;
use App\Models\Address;
use App\Services\AddressService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The customer's address book (account area). Another customer's address answers 404. */
class AddressController extends Controller
{
    public function __construct(private AddressService $addresses) {}

    public function index(Request $request): View
    {
        return view('shop.account.addresses.index', [
            'addresses' => $request->user()->addresses()->orderByDesc('is_default')->latest('id')->get(),
            'canAdd' => $this->addresses->canAdd($request->user()),
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        if (! $this->addresses->canAdd($request->user())) {
            return $this->full();
        }

        return view('shop.account.addresses.form', ['address' => new Address]);
    }

    public function store(AddressRequest $request): RedirectResponse
    {
        if (! $this->addresses->canAdd($request->user())) {
            return $this->full();
        }

        $this->addresses->create($request->user(), $request->validated());

        return redirect()->route('addresses.index')->with('status', __('The address was added.'));
    }

    public function edit(Request $request, int $address): View
    {
        return view('shop.account.addresses.form', ['address' => $this->find($request, $address)]);
    }

    public function update(AddressRequest $request, int $address): RedirectResponse
    {
        $this->addresses->update($this->find($request, $address), $request->validated());

        return redirect()->route('addresses.index')->with('status', __('The address was updated.'));
    }

    public function makeDefault(Request $request, int $address): RedirectResponse
    {
        $this->addresses->makeDefault($this->find($request, $address));

        return redirect()->route('addresses.index')->with('status', __('The default address was changed.'));
    }

    public function destroy(Request $request, int $address): RedirectResponse
    {
        $this->addresses->delete($this->find($request, $address));

        return redirect()->route('addresses.index')->with('status', __('The address was deleted.'));
    }

    private function find(Request $request, int $id): Address
    {
        return $request->user()->addresses()->findOrFail($id);
    }

    private function full(): RedirectResponse
    {
        return redirect()->route('addresses.index')
            ->with('error', __('You can save up to :max addresses. Delete one to add another.', ['max' => AddressService::MAX_PER_USER]));
    }
}
