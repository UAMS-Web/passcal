<?php

declare(strict_types=1);

return [

    // Default display timezone for the public calendar and feeds.
    'timezone' => env('PASSCAL_TIMEZONE', 'America/Chicago'),

    /*
     | Microsoft Graph (PLAN §4d) — Outlook calendar sync.
     |
     | Activation requires a UAMS tenant admin to create an Entra ID app
     | registration with application permission Calendars.Read, scoped to
     | opted-in mailboxes via an application access policy:
     |   New-ApplicationAccessPolicy -AppId <client_id> -PolicyScopeGroupId
     |     <mail-enabled security group> -AccessRight RestrictAccess
     | Then set the three env vars; GraphProvider::configured() flips on.
     */
    'graph' => [
        'tenant_id' => env('PASSCAL_GRAPH_TENANT_ID', ''),
        'client_id' => env('PASSCAL_GRAPH_CLIENT_ID', ''),
        'client_secret' => env('PASSCAL_GRAPH_CLIENT_SECRET', ''),
        // Shared secret in the webhook notification clientState for validation.
        'webhook_secret' => env('PASSCAL_GRAPH_WEBHOOK_SECRET', ''),
    ],

    /*
     | Entra ID OIDC SSO (PLAN §4e). Same app registration as Graph (add a web
     | redirect URI of APP_URL/auth/microsoft/callback and delegated openid,
     | profile, email permissions). SSO turns on when these are set.
     */
    'sso' => [
        'enabled' => filter_var(env('PASSCAL_SSO_ENABLED', false), FILTER_VALIDATE_BOOL),
        'tenant_id' => env('PASSCAL_GRAPH_TENANT_ID', ''),
        'client_id' => env('PASSCAL_GRAPH_CLIENT_ID', ''),
        'client_secret' => env('PASSCAL_GRAPH_CLIENT_SECRET', ''),
    ],

];
