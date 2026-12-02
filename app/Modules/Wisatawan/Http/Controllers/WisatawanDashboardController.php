<?php

namespace App\Modules\Wisatawan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Wisatawan\Services\TouristCartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

class WisatawanDashboardController extends Controller
{
    public function __construct(
        private readonly TouristCartService $cartService
    ) {}

    public function index(Request $request): View
    {
        $searchType = $request->string('search_type', 'package')->toString();
        $destination = $request->string('destination', 'Kali Sawah')->toString();
        $departureDate = $request->string('departure_date', '2026-10-20')->toString();
        $pax = max(1, min((int) $request->input('pax', 2), 30));
        $showAllDestinations = $request->boolean('all_destinations', false);

        $catalog = $this->cartService->catalogItems();
        $cart = $this->cartService->view($request);

        return view('wisatawan::dashboard', [
            'searchType' => in_array($searchType, ['package', 'ticket'], true) ? $searchType : 'package',
            'destination' => $destination,
            'departureDate' => $departureDate,
            'pax' => $pax,
            'showAllDestinations' => $showAllDestinations,
            'destinations' => $catalog['destination'],
            'packages' => $catalog['package'],
            'tickets' => $catalog['ticket'],
            'cart' => $cart,
        ]);
    }

    public function addToCart(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'item_type' => ['required', 'in:ticket,package,destination'],
            'item_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:20'],
            'departure_date' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        try {
            $this->cartService->add(
                request: $request,
                itemType: $validated['item_type'],
                itemId: (int) $validated['item_id'],
                quantity: (int) ($validated['quantity'] ?? 1),
                departureDate: $validated['departure_date'] ?? null,
                note: $validated['note'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return back()->with('cart_error', $e->getMessage());
        }

        return back()->with('cart_success', 'Item wisata ditambahkan ke keranjang.');
    }

    public function updateCartItem(Request $request, string $lineKey): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:20'],
        ]);

        $this->cartService->setQuantity($request, $lineKey, (int) $validated['quantity']);

        return back()->with('cart_success', 'Jumlah item di keranjang diperbarui.');
    }

    public function removeCartItem(Request $request, string $lineKey): RedirectResponse
    {
        $this->cartService->remove($request, $lineKey);

        return back()->with('cart_success', 'Item dihapus dari keranjang.');
    }

    public function clearCart(Request $request): RedirectResponse
    {
        $this->cartService->clear($request);

        return back()->with('cart_success', 'Keranjang dikosongkan.');
    }
}