<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Locale;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Changes the language of the signed-in user from the menu of the admin, without going through the profile.
 */
class UserLocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(Locale::isSupported($locale), 404);

        $user = $request->user();

        if ($user instanceof User) {
            $user->update(['locale' => $locale]);
        }

        return redirect()->back(fallback: Filament::getUrl());
    }
}
