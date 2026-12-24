<?php

/*
 * Laravel Boost is a development dependency: its MCP server (`php artisan boost:mcp`)
 * gives a coding assistant the documentation of the installed Filament, Livewire,
 * Tailwind and Laravel versions, the database schema and the application log.
 * Only what differs from the package's defaults is set here.
 */
return [

    /*
     * Boost can add an inline script to every page served locally, to pass the
     * browser's console on to the assistant. The public site's content security
     * policy allows no inline script, so there the script only logs a violation
     * on every page. Off unless a developer asks for it.
     */
    'browser_logs_watcher' => env('BOOST_BROWSER_LOGS_WATCHER', false),

];
