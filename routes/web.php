<?php

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\LiveWhaleFeedController;
use App\Http\Controllers\WidgetController;
use Illuminate\Support\Facades\Route;

// ── LiveWhale compatibility layer (PLAN §4a, D1) ─────────────────────────────
Route::prefix('live')->group(function () {
    Route::get('json/v2/events/{filters?}', [LiveWhaleFeedController::class, 'eventsV2'])
        ->where('filters', '.*');
    Route::get('{format}/events/{filters?}', [LiveWhaleFeedController::class, 'events'])
        ->where(['format' => 'json|ical|rss', 'filters' => '.*']);
    Route::get('image/{path}', [LiveWhaleFeedController::class, 'image'])
        ->where('path', '.*');
    Route::get('widget/render', [WidgetController::class, 'render']);
});

// Entra ID SSO (inactive until PASSCAL_SSO_ENABLED — PLAN §4e).
Route::get('auth/microsoft', [App\Http\Controllers\SsoController::class, 'redirect']);
Route::get('auth/microsoft/callback', [App\Http\Controllers\SsoController::class, 'callback']);

// Microsoft Graph change notifications (CSRF-exempt JSON endpoint).
Route::post('webhooks/graph', App\Http\Controllers\GraphWebhookController::class)
    ->withoutMiddleware([Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);

// lwcw.js at the exact path the UAMS WordPress theme hardcodes
// (uams-2020/blocks/livewhale.php:80).
Route::get('livewhale/theme/core/scripts/lwcw.js', [WidgetController::class, 'script']);

// ── Public calendar ───────────────────────────────────────────────────────────
Route::get('/', [CalendarController::class, 'index'])->name('calendar');
Route::get('registration/{token}/cancel', [App\Http\Controllers\RegistrationController::class, 'cancel'])
    ->name('registration.cancel');
Route::get('submit', [App\Http\Controllers\SubmissionController::class, 'create'])->name('submit');
Route::post('submit', [App\Http\Controllers\SubmissionController::class, 'store'])->name('submit.store');
Route::get('submit/thanks', [App\Http\Controllers\SubmissionController::class, 'thanks'])->name('submit.thanks');
Route::post('{group:slug}/event/{event}/register', [App\Http\Controllers\RegistrationController::class, 'store'])
    ->name('registration.store');
Route::get('{group:slug}/event/{idSlug}', [CalendarController::class, 'event'])
    ->where('idSlug', '[0-9]+(-.*)?')->name('event.show');
Route::get('{group:slug}', [CalendarController::class, 'group'])->name('group.show');
