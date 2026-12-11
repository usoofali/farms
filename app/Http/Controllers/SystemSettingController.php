<?php

namespace App\Http\Controllers;

use App\Http\Requests\SystemSettingUpdateRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SystemSettingController extends Controller
{
    public function index(): Response
    {
        $settings = SystemSetting::query()
            ->orderBy('group')
            ->orderBy('key')
            ->get()
            ->map(static fn (SystemSetting $setting): array => [
                'id' => $setting->id,
                'group' => $setting->group,
                'key' => $setting->key,
                'value' => $setting->value['value'] ?? $setting->value,
                'meta' => is_array($setting->value) ? $setting->value : [],
                'description' => $setting->description,
            ]);

        return Inertia::render('admin/settings/Index', [
            'settings' => $settings,
        ]);
    }

    public function update(SystemSettingUpdateRequest $request, AuditLogger $auditLogger): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $actor, $auditLogger): void {
            foreach ($request->validated('settings') as $item) {
                $setting = SystemSetting::query()->where('key', $item['key'])->firstOrFail();
                $oldValue = $setting->value;
                $newPayload = is_array($setting->value)
                    ? [...$setting->value, 'value' => $item['value']]
                    : ['value' => $item['value']];

                $setting->update([
                    'value' => $newPayload,
                    'updated_by' => $actor->id,
                ]);

                $auditLogger->log(
                    action: 'updated',
                    auditable: $setting,
                    oldValues: ['key' => $setting->key, 'value' => $oldValue],
                    newValues: ['key' => $setting->key, 'value' => $newPayload],
                );
            }
        });

        return back()->with('success', 'System settings updated.');
    }
}
