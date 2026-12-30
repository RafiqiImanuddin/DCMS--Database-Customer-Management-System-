<?php

namespace App\Http\Controllers;

use App\Models\KpiCriterion;
use App\Services\SopModuleService;
use App\Support\RouteCipher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuidanceController extends Controller
{
    /**
     * Display the Guidance & SOP page.
     * Superadmin receives full formulas (repeat order prediction algorithms & weighted KPI calculation).
     * Staff admin receives general operational SOPs only.
     */
    public function index(Request $request, SopModuleService $sopModules): View
    {
        abort_unless($request->user()?->canAccessFeature('guidance'), 403, 'Akses terbatas: Fitur Panduan & SOP tidak diaktifkan untuk akun Anda.');
        $user = $request->user();
        $isSuperAdmin = $user && $user->isSuperAdmin();

        $defaultTab = $isSuperAdmin ? 'formula_potensi' : 'sop_chat';
        $activeTab = $request->string('tab', $defaultTab)->toString();

        // Enforce strict authorization: non-superadmin cannot access formula tabs
        if (! $isSuperAdmin && in_array($activeTab, ['formula_potensi', 'formula_penilaian'], true)) {
            $activeTab = 'sop_chat';
        }

        $kpiCriteria = KpiCriterion::query()->active()->orderBy('sort_order')->get();
        $modules = $sopModules->getModules();

        return view('guidance.index', compact('isSuperAdmin', 'activeTab', 'kpiCriteria', 'user', 'modules'));
    }

    /**
     * Create or update a step-by-step SOP & Cross-Selling/Up-Selling module (Superadmin only).
     */
    public function saveModule(Request $request, SopModuleService $sopModules): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas: Hanya Superadmin yang dapat memperbarui modul SOP.');

        $validated = $request->validate([
            'id' => ['nullable', 'string', 'max:60'],
            'order' => ['required', 'integer', 'min:1', 'max:100'],
            'category' => ['required', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:200'],
            'role_target' => ['required', 'string', 'max:150'],
            'items_badge' => ['nullable', 'string', 'max:200'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'catatan_template' => ['nullable', 'string', 'max:500'],
            'steps' => ['required', 'array', 'min:1', 'max:30'],
            'steps.*.title' => ['required', 'string', 'max:200'],
            'steps.*.pic' => ['nullable', 'string', 'max:120'],
            'steps.*.instruction' => ['required', 'string', 'max:2000'],
            'steps.*.script' => ['nullable', 'string', 'max:2000'],
            'steps.*.output' => ['nullable', 'string', 'max:500'],
        ]);

        $actorName = (string) ($request->user()?->name ?: 'Superadmin');
        $sopModules->upsertModule($validated, $actorName);

        return redirect()->to(RouteCipher::url('guidance.index', ['tab' => 'modul']))
            ->with('success', 'Modul "'.$validated['title'].'" berhasil disimpan dan diperbarui untuk seluruh tim.');
    }

    /**
     * Delete a specific SOP module (Superadmin only).
     */
    public function deleteModule(Request $request, string $moduleId, SopModuleService $sopModules): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas: Hanya Superadmin yang dapat menghapus modul SOP.');

        $sopModules->deleteModule($moduleId);

        return redirect()->to(RouteCipher::url('guidance.index', ['tab' => 'modul']))
            ->with('success', 'Modul berhasil dihapus.');
    }

    /**
     * Reset all SOP modules back to system defaults (Superadmin only).
     */
    public function resetModules(Request $request, SopModuleService $sopModules): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Akses terbatas: Hanya Superadmin yang dapat mereset modul SOP.');

        $sopModules->resetToDefault();

        return redirect()->to(RouteCipher::url('guidance.index', ['tab' => 'modul']))
            ->with('success', 'Seluruh modul berhasil dikembalikan ke template standar bawaan.');
    }

    /**
     * Dismiss login guidance modal for current session.
     */
    public function dismissLoginPrompt(Request $request): JsonResponse
    {
        $request->session()->forget('show_login_guidance');

        return response()->json(['success' => true]);
    }
}
