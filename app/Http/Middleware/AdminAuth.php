<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminAuth
{
    /**
     * Ingelogd als personeel of eigenaar. Een eigenaar die te lang niets
     * doet, wordt uitgelogd: zo blijft Financieel niet open op een scherm
     * waar personeel of een klant langs komt.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!session('admin_authenticated')) {
            return $this->toLogin($request);
        }

        if (session('admin_role') === 'owner') {
            $idleSeconds = max(1, (int) config('admin.owner_idle_minutes', 15)) * 60;
            $lastActivity = (int) session('admin_last_activity', 0);

            if (now()->getTimestamp() - $lastActivity > $idleSeconds) {
                session()->forget(['admin_authenticated', 'admin_username', 'admin_role', 'admin_last_activity']);

                return $this->toLogin($request)
                    ->with('success', 'Je was een tijd niet actief. Log opnieuw in.');
            }
        }

        session(['admin_last_activity' => now()->getTimestamp()]);

        return $next($request);
    }

    private function toLogin(Request $request): \Illuminate\Http\RedirectResponse
    {
        if ($request->isMethod('GET')) {
            session(['url.intended' => $request->fullUrl()]);
        }

        return redirect()->route('admin.login');
    }
}
