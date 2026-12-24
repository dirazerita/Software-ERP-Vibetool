<?php

/*
| Masuk dengan akun kantor (OpenID Connect). Tombolnya muncul di halaman masuk bila ID dan rahasianya diisi di .env.
| Alamat balik yang didaftarkan di penyedia: https://alamat-anda/masuk/{google|microsoft|oidc}/kembali
*/
return [
    'google' => [
        'label' => 'Google', 'issuer' => 'https://accounts.google.com',
        'id' => env('SSO_GOOGLE_ID'), 'secret' => env('SSO_GOOGLE_SECRET'),
        // Batasi ke satu domain Google Workspace bila perlu, misalnya perusahaan.co.id.
        'domain' => env('SSO_GOOGLE_DOMAIN'),
    ],
    'microsoft' => [
        // Tenant wajib ID direktori perusahaan sendiri, bukan "common", supaya email dari direktori lain tidak dipercaya.
        'label' => 'Microsoft', 'issuer' => env('SSO_MICROSOFT_TENANT') ? 'https://login.microsoftonline.com/'.env('SSO_MICROSOFT_TENANT').'/v2.0' : null,
        'id' => env('SSO_MICROSOFT_ID'), 'secret' => env('SSO_MICROSOFT_SECRET'), 'trust_email' => true,
    ],
    'oidc' => [
        // Keycloak, Okta, Authentik, Zitadel, dan penyedia OpenID Connect lain.
        'label' => env('SSO_OIDC_NAMA', 'akun kantor'), 'issuer' => env('SSO_OIDC_ISSUER'),
        'id' => env('SSO_OIDC_ID'), 'secret' => env('SSO_OIDC_SECRET'), 'trust_email' => (bool) env('SSO_OIDC_PERCAYA_EMAIL', false),
    ],
];
