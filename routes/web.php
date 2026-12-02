<?php

declare(strict_types=1);

use App\Http\Controllers\SsoController;
use App\Http\Controllers\GraphWebhookController;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\SubmissionController;

use App\Http\Controllers\CalendarController;
use App\Http\Controllers\LiveWhaleFeedController;
use App\Http\Controllers\WidgetController;
use Illuminate\Support\Facades\Route;

// ── LiveWhale compatibility layer (PLAN §4a, D1) ─────────────────────────────
Route::prefix('live')->group(function (): void {
    Route::get('json/v2/events/{filters?}', [LiveWhaleFeedController::class, 'eventsV2'])
        ->where('filters', '.*');
    Route::get('{format}/events/{filters?}', [LiveWhaleFeedController::class, 'events'])
        ->where(['format' => 'json|ical|rss', 'filters' => '.*']);
    Route::get('image/{path}', [LiveWhaleFeedController::class, 'image'])
        ->where('path', '.*');
    Route::get('widget/render', [WidgetController::class, 'render']);
});

// Entra ID SSO (inactive until PASSCAL_SSO_ENABLED — PLAN §4e).
Route::get('auth/microsoft', [SsoController::class, 'redirect']);
Route::get('auth/microsoft/callback', [SsoController::class, 'callback']);

// Microsoft Graph change notifications (CSRF-exempt JSON endpoint).
Route::post('webhooks/graph', GraphWebhookController::class)
    ->withoutMiddleware([ValidateCsrfToken::class]);

// lwcw.js at the exact path the UAMS WordPress theme hardcodes
// (uams-2020/blocks/livewhale.php:80).
Route::get('livewhale/theme/core/scripts/lwcw.js', [WidgetController::class, 'script']);

// ── Public calendar ───────────────────────────────────────────────────────────
Route::get('/', [CalendarController::class, 'index'])->name('calendar');
Route::get('registration/{token}/cancel', [RegistrationController::class, 'cancel'])
    ->name('registration.cancel');
Route::get('submit', [SubmissionController::class, 'create'])->name('submit');
Route::post('submit', [SubmissionController::class, 'store'])->name('submit.store');
Route::get('submit/thanks', [SubmissionController::class, 'thanks'])->name('submit.thanks');
Route::post('{group:slug}/event/{event}/register', [RegistrationController::class, 'store'])
    ->name('registration.store');
Route::get('{group:slug}/event/{idSlug}', [CalendarController::class, 'event'])
    ->where('idSlug', '[0-9]+(-.*)?')->name('event.show');
Route::get('{group:slug}', [CalendarController::class, 'group'])->name('group.show');
