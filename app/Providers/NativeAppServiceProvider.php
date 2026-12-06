<?php

namespace App\Providers;

use Native\Desktop\Contracts\ProvidesPhpIni;
use Native\Desktop\Facades\Menu;
use Native\Desktop\Facades\Window;

/**
 * Desktop (NativePHP / Electron) bootstrap.
 *
 * When KDH_SERVER_URL is blank, the packaged Laravel app and its private SQLite database run
 * locally so the shop can operate before hosting is ready. When a hosted URL is configured, the
 * window instead opens that server's login page and no database credentials ship in the installer.
 */
class NativeAppServiceProvider implements ProvidesPhpIni
{
    public function boot(): void
    {
        $serverUrl = rtrim((string) config('nativephp.server_url', ''), '/');

        $window = Window::open()
            ->title((string) config('nativephp.app_name', 'Khadavli Digital Hub'))
            ->width(1366)
            ->height(820)
            ->minWidth(1024)
            ->minHeight(640)
            ->rememberState();

        if ($serverUrl !== '') {
            $window->url($serverUrl.'/login');
        }

        Menu::create(
            Menu::app(),
            Menu::edit(),
            Menu::view(),
            Menu::window(),
        );
    }

    /** @return array<string, string> */
    public function phpIni(): array
    {
        return [
            'memory_limit' => '256M',
            'upload_max_filesize' => '20M',
            'post_max_size' => '25M',
            'date.timezone' => 'Asia/Kolkata',
        ];
    }
}
