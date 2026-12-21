<?php

return [
    // Keep all three gates off until staging and actual shop hardware acceptance.
    'api_enabled' => (bool) env('PRINT_AGENT_API_ENABLED', false),
    'prepare_artifacts' => (bool) env('PRINT_AGENT_PREPARE_ARTIFACTS', false),
    'auto_release' => (bool) env('PRINT_AGENT_AUTO_RELEASE', false),
    'pdftocairo' => env('PRINT_AGENT_PDFTOCAIRO', 'pdftocairo'),
];
