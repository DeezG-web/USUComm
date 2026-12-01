<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    private array $keys = [
        'app_name',
        'app_description',
        'official_email',
        'language',
        'timezone',
        'require_email_verification',
        'require_nim_verification',
        'manual_verification',
        'pre_verification_status',
        'session_lifetime',
        'password_min_length',
        'moderation_categories',
        'temporary_ban_default',
        'moderation_policy',
        'notify_verification',
        'notify_reports',
        'notify_appeals',
        'notify_activities',
    ];

    public function edit()
    {
        $settings = SystemSetting::whereIn('key', $this->keys)->pluck('value', 'key')->all();

        return view('admin.settings.edit', compact('settings'));
    }

    public function update(Request $request)
    {
        $request->validate([
            'app_name' => 'required|string|max:100',
            'official_email' => 'required|email',
            'timezone' => 'required|string|max:100|timezone',
            'session_lifetime' => 'required|integer|min:5|max:10080',
            'password_min_length' => 'required|integer|min:6|max:32',
            'temporary_ban_default' => 'required|integer|min:1|max:365',
        ]);

        $boolean = [
            'require_email_verification',
            'require_nim_verification',
            'manual_verification',
            'notify_verification',
            'notify_reports',
            'notify_appeals',
            'notify_activities',
        ];

        foreach ($this->keys as $key) {
            $value = in_array($key, $boolean, true)
                ? ($request->has($key) ? '1' : '0')
                : (string) $request->input($key, '');

            SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        }

        SystemSetting::clearCache();

        AuditLog::create([
            'admin_id' => $request->user()->id,
            'action' => 'Updated system settings',
            'subject_type' => SystemSetting::class,
            'changes' => $request->except('_token', '_method'),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Pengaturan sistem berhasil diperbarui.');
    }
}
