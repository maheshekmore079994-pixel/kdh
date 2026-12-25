<?php

/*
|--------------------------------------------------------------------------
| Shop print agent (Windows tray app, repo kdh-print-agent)
|--------------------------------------------------------------------------
| Device API contract: docs/print-agent-v1.openapi.json. Nothing here is a secret.
*/

return [
    // A claimed attempt with no `begin` inside this window is released back to the queue (no invocation possible).
    'claim_timeout_seconds' => 600,
    // Authorisation window handed out by `begin`; never later than the artifact expiry.
    'begin_window_seconds' => 180,
    // Poll intervals returned by heartbeat / empty claims.
    'poll_seconds' => ['active' => 5, 'idle' => 15, 'disabled' => 30],
    // A device without a heartbeat for this long is shown as offline.
    'offline_after_seconds' => 90,
    // Pairing codes are single-use and short-lived.
    'pairing_ttl_minutes' => 20,

    // Agent package served to the one-line installer (built with tools/publish.ps1 -FrameworkDependent in kdh-print-agent).
    'package' => resource_path('print-agent/KdhPrintAgent-win-x64.zip'),

    // Pinned print engine (downloaded by the installer from the upstream release, verified by SHA-256).
    'sumatra' => [
        'version' => '3.6.1',
        'url' => 'https://www.sumatrapdfreader.org/dl/rel/3.6.1/SumatraPDF-3.6.1-64.zip',
        'zip_sha256' => '98b33a518d42986856d225064b0cd2d3643ecf78cbf84ab873d26cc51877a544',
        'exe' => 'SumatraPDF-3.6.1-64.exe',
        'exe_sha256' => '719f689b34f47be8ca105ce8484948474dafde0e106bab599e4a89326070c3d0',
    ],

    // .NET Desktop Runtime installed per-user by the installer when missing (official dotnet-install script).
    'dotnet' => ['channel' => '10.0', 'install_script' => 'https://dot.net/v1/dotnet-install.ps1'],

    // Microsoft Edge WebView2 Evergreen bootstrapper (official fwlink). KDH Desktop shows the website through it;
    // the installer verifies the Microsoft Authenticode signature before running it.
    'webview2_bootstrapper' => 'https://go.microsoft.com/fwlink/p/?LinkId=2124703',
];
