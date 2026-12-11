<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Alleen het eigenaar-account: omzet, Mollie-kosten en het maandoverzicht */
class OwnerAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (session('admin_role') !== 'owner') {
            return redirect()->route('admin.orders')
                ->with('error', 'Financieel is alleen zichtbaar voor de eigenaar.');
        }

        return $next($request);
    }
}
