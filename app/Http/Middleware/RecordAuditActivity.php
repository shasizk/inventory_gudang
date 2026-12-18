<?php

namespace App\Http\Middleware;

use App\Models\AuditLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class RecordAuditActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeName = $request->route()?->getName();
        $actorBefore = $request->user();
        $shouldRecord = $this->shouldRecord($request, $routeName);
        $response = $next($request);

        if ($shouldRecord && $routeName) {
            $actor = $request->user() ?? $actorBefore;
            $action = $this->action($routeName, $request->method());

            AuditLog::create([
                'user_id' => $actor?->getAuthIdentifier(),
                'user_name' => Str::limit((string) ($actor?->name ?? 'Tamu'), 100, ''),
                'role' => $actor?->role,
                'module' => $this->module($routeName),
                'action' => $action,
                'description' => $routeName . ' · HTTP ' . $response->getStatusCode(),
                'ip' => $request->ip(),
                'at' => now(),
            ]);
        }

        return $response;
    }

    private function shouldRecord(Request $request, ?string $routeName): bool
    {
        if (! $routeName || $routeName === 'ajax.rfid.barcode-lookup') {
            return false;
        }

        return in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            || ($request->isMethod('GET') && Str::endsWith($routeName, '.export'));
    }

    private function action(string $routeName, string $method): string
    {
        if (Str::contains($routeName, 'login')) {
            return 'login';
        }
        if (Str::contains($routeName, 'logout')) {
            return 'logout';
        }
        if (Str::contains($routeName, 'register')) {
            return 'register';
        }
        if (Str::contains($routeName, 'otp')) {
            return 'verify';
        }
        if (Str::endsWith($routeName, '.export')) {
            return 'export';
        }
        if (Str::endsWith($routeName, '.return')) {
            return 'return';
        }
        if (Str::endsWith($routeName, '.scan')) {
            return 'scan';
        }
        if (Str::endsWith($routeName, '.store')) {
            return 'create';
        }
        if (Str::endsWith($routeName, '.update') || Str::endsWith($routeName, '.password')) {
            return 'update';
        }
        if (Str::endsWith($routeName, '.destroy') || Str::endsWith($routeName, '.remove')) {
            return 'delete';
        }

        return match ($method) {
            'POST' => 'create',
            'PUT', 'PATCH' => 'update',
            'DELETE' => 'delete',
            default => 'other',
        };
    }

    private function module(string $routeName): string
    {
        return match (true) {
            Str::startsWith($routeName, 'barang-masuk.') => 'Barang masuk',
            Str::startsWith($routeName, 'barang-keluar.'), Str::startsWith($routeName, 'stok.') => 'Barang keluar',
            Str::startsWith($routeName, 'ajax.barang.keluar.') => 'Barang keluar',
            Str::startsWith($routeName, 'ajax.barang.lookup') => 'Barang masuk',
            Str::startsWith($routeName, 'peminjaman.') => 'Peminjaman',
            Str::startsWith($routeName, 'cards.'), Str::startsWith($routeName, 'users.') => 'Pengguna & kartu',
            Str::startsWith($routeName, 'laporan.') => 'Laporan',
            Str::startsWith($routeName, 'profile.') => 'Profil',
            Str::startsWith($routeName, 'history.') => 'Riwayat',
            Str::startsWith($routeName, 'login'), Str::startsWith($routeName, 'logout'), Str::startsWith($routeName, 'register'), Str::startsWith($routeName, 'otp.') => 'Autentikasi',
            Str::startsWith($routeName, 'ajax.') => 'Operasional',
            default => 'Sistem',
        };
    }
}
