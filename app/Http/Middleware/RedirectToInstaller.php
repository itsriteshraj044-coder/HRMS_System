<?php

namespace App\Http\Middleware;

use App\Support\Install\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Until installation is complete, every page leads to the web installer. */
class RedirectToInstaller
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Installer::isInstalled() && ! $request->is('install', 'install/*')) {
            return redirect('/install');
        }

        return $next($request);
    }
}
