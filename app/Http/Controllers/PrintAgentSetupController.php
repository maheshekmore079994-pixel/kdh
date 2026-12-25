<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Public, secret-free installer endpoints for the shop PC: the one-line PowerShell setup script, the agent package
 * and its checksum manifest. The pairing code travels only in the shop PC's shell session, never in a URL.
 */
class PrintAgentSetupController extends Controller
{
    public function script(): Response
    {
        $stub = (string) file_get_contents(resource_path('print-agent/setup.ps1.stub'));
        $sumatra = (array) config('print-agent.sumatra');
        $dotnet = (array) config('print-agent.dotnet');
        $script = strtr($stub, [
            '{{SERVER}}' => rtrim((string) url('/'), '/'),
            '{{GENERATED}}' => now()->format('d M Y, h:i A'),
            '{{MANIFEST_URL}}' => route('scan-print.agent.manifest'),
            '{{PACKAGE_URL}}' => route('scan-print.agent.package'),
            '{{SUMATRA_URL}}' => (string) $sumatra['url'],
            '{{SUMATRA_ZIP_SHA}}' => (string) $sumatra['zip_sha256'],
            '{{SUMATRA_EXE}}' => (string) $sumatra['exe'],
            '{{SUMATRA_EXE_SHA}}' => (string) $sumatra['exe_sha256'],
            '{{SUMATRA_VERSION}}' => (string) $sumatra['version'],
            '{{DOTNET_CHANNEL}}' => (string) $dotnet['channel'],
            '{{DOTNET_INSTALL}}' => (string) $dotnet['install_script'],
            '{{WEBVIEW2_BOOTSTRAPPER}}' => (string) config('print-agent.webview2_bootstrapper'),
        ]);

        return response($script, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function manifest(): JsonResponse
    {
        return response()->json($this->packageInfo())->header('Cache-Control', 'no-store');
    }

    public function package(): BinaryFileResponse
    {
        $path = (string) config('print-agent.package');
        abort_unless(is_file($path), 404);

        return response()->download($path, 'KdhPrintAgent-win-x64.zip', [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @return array{available: bool, version: string|null, sha256: string|null, size: int|null} */
    public static function packageInfo(): array
    {
        $path = (string) config('print-agent.package');
        if (! is_file($path)) {
            return ['available' => false, 'version' => null, 'sha256' => null, 'size' => null];
        }
        $mtime = (int) filemtime($path);
        $versionFile = dirname($path).'/VERSION';

        return Cache::remember('print-agent.package.'.$mtime, now()->addDay(), fn (): array => [
            'available' => true,
            'version' => is_file($versionFile) ? trim((string) file_get_contents($versionFile)) : null,
            'sha256' => hash_file('sha256', $path) ?: null,
            'size' => (int) filesize($path),
        ]);
    }
}
