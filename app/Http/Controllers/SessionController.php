<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SessionController
{
    public function create(): View
    {
        return view('login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        if (!Auth::attempt($data)) {
            throw ValidationException::withMessages(['email' => 'The email or password was incorrect.']);
        }

        $request->session()->regenerate();
        $user = $request->user();

        if ($user->isBusinessAdmin()) {
            return redirect()->intended(route('workspace.index'));
        }

        $defaultRoute = match ($user->role) {
            User::ROLE_DESIGNER_PREPRESS => route('orders.index'),
            User::ROLE_SALES_STAFF => route('order-changes.index'),
            User::ROLE_INVENTORY_STAFF => route('inventory.index'),
            User::ROLE_PRODUCTION_STAFF => route('scheduling.index'),
            default => route('catalogue.index'),
        };

        return $user->role === User::ROLE_CUSTOMER
            ? to_route('catalogue.index')
            : redirect()->intended($defaultRoute);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('catalogue.index');
    }
}
