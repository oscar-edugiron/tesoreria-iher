<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Los identificadores de la URL son enteros de hasta 18 dígitos: sin
        // esto MySQL convertiría «1abc» en 1 y un número enorme desbordaría.
        foreach (['student', 'enrollment', 'charge', 'receipt', 'fee', 'chargeConcept', 'academicYear', 'user', 'proposal', 'subsede', 'subsedeContribution', 'documentRequest'] as $parameter) {
            Route::pattern($parameter, '[0-9]{1,18}');
        }

        RateLimiter::for('login', function (Request $request): Limit {
            return Limit::perMinute(5)->by(Str::transliterate(
                Str::lower($request->string('email')).'|'.$request->ip()
            ));
        });
    }
}
