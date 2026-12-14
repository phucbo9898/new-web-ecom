<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\GuestAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * "Set your password" for an account created at guest checkout, reached from the signed link in the
 * order email (route middleware `signed`). Once a password exists the link only points to the login page.
 */
class SetPasswordController extends Controller
{
    use Localizable;

    public function __construct(private GuestAccountService $accounts) {}

    public function show(Request $request, User $user): View|RedirectResponse
    {
        if ($this->accounts->hasPassword($user)) {
            return $this->alreadySet();
        }

        return view('auth.set-password', [
            'user' => $user,
            'action' => $request->fullUrl(),
            'alternateUrls' => $this->alternateUrls($request, $user),
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        if ($this->accounts->hasPassword($user)) {
            return $this->alreadySet();
        }

        $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);
        $this->accounts->setPassword($user, (string) $request->input('password'));

        return redirect()->route('login')->with('status', __('Your password has been set. You can now log in.'));
    }

    private function alreadySet(): RedirectResponse
    {
        return redirect()->route('login')->with('status', __('Your password is already set. Please log in.'));
    }

    /** The same link in each language, keeping its expiry (switching language must not extend it). */
    private function alternateUrls(Request $request, User $user): array
    {
        $expires = now()->setTimestamp((int) $request->query('expires'));

        return collect(config('app.supported_locales'))->mapWithKeys(fn (string $locale) => [
            $locale => $this->withLocale($locale, fn () => URL::temporarySignedRoute('password.setup', $expires, ['user' => $user->id])),
        ])->all();
    }
}
