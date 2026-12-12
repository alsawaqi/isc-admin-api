<?php

namespace App\Http\Controllers;

use App\Models\ConxNotificationDevice;
use App\Models\User;
use App\Support\Notifications\AdminOrderNotifications;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificationDeviceController extends Controller
{
    public function storeOrUpdate(Request $request)
    {
        $user = $request->user();
        abort_unless($user instanceof User && AdminOrderNotifications::allowed($user), 403);

        $data = $request->validate([
            'device_id' => 'required|string|max:255',  // Beams device ID
            'device_name' => 'nullable|string|max:255',
            'browser_name' => 'nullable|string|max:100',
            'browser_version' => 'nullable|string|max:50',
            'os_name' => 'nullable|string|max:100',
            'os_version' => 'nullable|string|max:50',
            'user_agent' => 'nullable|string|max:1024',
        ]);

        $agent = $data['user_agent'] ?? $request->userAgent();
        $record = DB::transaction(function () use ($user, $data, $request, $agent) {
            // Serialize the handoff, including concurrent first registrations on SQL Server.
            $device = ConxNotificationDevice::where('beams_device_id', $data['device_id']);
            $device->lockForUpdate()->get(['id']);
            $device->where('user_id', '<>', $user->id)
                ->where('is_enabled', true)
                ->update(['is_enabled' => false]);

            return ConxNotificationDevice::updateOrCreate(
                [
                    'user_id' => $user->id,
                    'beams_device_id' => $data['device_id'],
                ],
                [
                    'device_name' => $data['device_name'] ?? null,
                    'browser_name' => $data['browser_name'] ?? null,
                    'browser_version' => $data['browser_version'] ?? null,
                    'os_name' => $data['os_name'] ?? null,
                    'os_version' => $data['os_version'] ?? null,
                    'user_agent' => $agent === null ? null : mb_substr($agent, 0, 1024),
                    'ip_address' => $request->ip(),
                    'is_enabled' => true,
                    'last_seen_at' => now(),
                ]
            );
        }, 3);

        return response()->json([
            'status' => 'ok',
            'id' => $record->id,
            'interest' => 'admin-orders-'.hash('sha256', $user->id.':'.$data['device_id']),
        ]);
    }

    public function disableCurrentDevice(Request $request)
    {
        // A revoked admin must still be able to disconnect their own device.
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $data = $request->validate([
            'device_id' => 'required|string|max:255',   // Beams device id
        ]);

        ConxNotificationDevice::where('user_id', $user->id)
            ->where('beams_device_id', $data['device_id'])
            ->update([
                'is_enabled' => false,
                'last_seen_at' => now(),
            ]);

        return response()->json(['status' => 'ok']);
    }
}
