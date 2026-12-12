<?php

namespace App\Http\Controllers;

use App\Support\RouteCipher;
use Illuminate\Http\Request;

class EncryptedRouteController extends Controller
{
    /**
     * Dispatch an incoming encrypted route token to its corresponding controller action.
     */
    public function __invoke(Request $request, string $token)
    {
        // Bersihkan token dari query string ganda atau karakter pemisah URL yang tidak disengaja
        if (str_contains($token, '?')) {
            $parts = explode('?', $token, 2);
            $token = $parts[0];
            parse_str($parts[1] ?? '', $extra);
            if (! empty($extra)) {
                $request->query->add($extra);
            }
        }

        $decoded = RouteCipher::decode($token);
        if (! $decoded || ! isset(RouteCipher::ROUTE_MAP[$decoded['route']])) {
            // Fallback toleran jika ada parameter tab yang dikirimkan
            if ($request->has('tab')) {
                $tab = (int) $request->query('tab');
                if ($tab >= 1 && $tab <= 12) {
                    return redirect()->to(RouteCipher::url('workspace-sosmed.index', ['tab' => $tab]));
                }
            }

            abort(404, 'Tautan routing terenkripsi tidak valid.');
        }

        $config = RouteCipher::ROUTE_MAP[$decoded['route']];
        $controllerClass = $config['controller'];
        $method = $config['method'];

        $routeParams = $decoded['params'] ?? [];
        if (! empty($routeParams)) {
            $request->query->add($routeParams);
            if ($request->route()) {
                foreach ($routeParams as $key => $val) {
                    $request->route()->setParameter($key, $val);
                }
            }
        }

        // Tangani token lama/stale untuk detail batch yang kehilangan parameter {batch}
        if ($controllerClass === BroadcastReportController::class
            && in_array($method, ['showBatch', 'downloadBatch'], true)
            && empty($routeParams['batch'])
            && ! $request->filled('batch')) {
            if ($request->wantsJson() || $request->ajax() || $request->query('format') === 'json') {
                return response()->json([
                    'success' => false,
                    'message' => 'Data campaign tidak ditemukan pada tautan ini.',
                ], 404);
            }

            return redirect()->to(RouteCipher::url('broadcasts.index'))
                ->with('info', 'Tautan detail campaign diperbarui. Silakan pilih batch dari daftar Manage Broadcast.');
        }

        $controller = app()->make($controllerClass);
        $callArgs = array_merge(['request' => $request], $routeParams);

        // Pastikan parameter Eloquent Model terikat otomatis saat dipanggil via container
        if (method_exists($controller, $method)) {
            $reflection = new \ReflectionMethod($controller, $method);
            foreach ($reflection->getParameters() as $param) {
                $paramName = $param->getName();
                $paramType = $param->getType();
                if ($paramType instanceof \ReflectionNamedType
                    && ! $paramType->isBuiltin()
                    && is_subclass_of($paramType->getName(), \Illuminate\Database\Eloquent\Model::class)
                    && array_key_exists($paramName, $callArgs)
                    && is_scalar($callArgs[$paramName])) {
                    $modelClass = $paramType->getName();
                    $callArgs[$paramName] = $modelClass::findOrFail($callArgs[$paramName]);
                }
            }
        }

        return app()->call([$controller, $method], $callArgs);
    }
}
