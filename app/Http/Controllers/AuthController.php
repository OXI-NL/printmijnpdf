<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    /**
     * Toon login pagina
     */
    public function showLogin()
    {
        // Als al ingelogd, redirect naar admin
        if (session('admin_authenticated')) {
            return redirect()->route('admin.orders');
        }

        return view('admin.login');
    }

    /**
     * Verwerk login
     */
    public function login(Request $request)
    {
        $request->validate([
            'username' => 'required',
            'password' => 'required',
        ]);

        // Personeelsaccount; de terugvalwaarden gaan weg zodra ADMIN_USERNAME/ADMIN_PASSWORD op productie staan
        $validUsername = config('admin.username', 'Printoperator_3');
        $validPassword = config('admin.password', '#AeG$%^print_2026!');

        $username = (string) $request->input('username');
        $password = (string) $request->input('password');

        $role = null;
        if (self::matches($username, $password, config('admin.owner_username'), config('admin.owner_password'))) {
            $role = 'owner';
        } elseif (self::matches($username, $password, $validUsername, $validPassword)) {
            $role = 'staff';
        }

        if ($role !== null) {
            $request->session()->regenerate();
            session([
                'admin_authenticated' => true,
                'admin_username' => $username,
                'admin_role' => $role,
                'admin_last_activity' => now()->getTimestamp(),
            ]);

            return redirect()->intended(route('admin.orders'));
        }

        return back()->withErrors([
            'login' => 'Ongeldige gebruikersnaam of wachtwoord.',
        ])->withInput($request->only('username'));
    }

    /**
     * Uitloggen
     */
    public function logout(Request $request)
    {
        session()->forget(['admin_authenticated', 'admin_username', 'admin_role', 'admin_last_activity']);
        $request->session()->regenerateToken();
        
        return redirect()->route('admin.login')->with('success', 'Je bent uitgelogd.');
    }

    /** Vergelijkt in constante tijd; een account zonder ingestelde gegevens bestaat niet */
    private static function matches(string $username, string $password, ?string $validUsername, ?string $validPassword): bool
    {
        if ($validUsername === null || $validUsername === '' || $validPassword === null || $validPassword === '') {
            return false;
        }

        return hash_equals($validUsername, $username) && hash_equals($validPassword, $password);
    }
}
