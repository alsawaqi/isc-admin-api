<?php

namespace Tests\Feature\System;

use App\Models\ConxDatabaseNotification;
use App\Models\SecurityPermission;
use App\Models\SecurityRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AdminOrderNotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        Schema::create('Secx_Admin_User_Master_T', fn (Blueprint $table) => $table->id());
        DB::table('Secx_Admin_User_Master_T')->insert([['id' => 7], ['id' => 8]]);
        (require database_path('migrations/2025_03_13_123350_create_notificaitons_table.php'))->up();
        (require database_path('migrations/2025_11_15_122229_conx__notifications__devices_table.php'))->up();
    }

    private function signIn(int $id, string $permission, ?int $blocked = null, bool $viaRole = false): void
    {
        $admin = new User;
        $admin->setRawAttributes(['id' => $id, 'No_Login' => $blocked]);
        $grant = new SecurityPermission;
        $grant->setRawAttributes(['id' => 10, 'name' => $permission]);
        $role = new SecurityRole;
        $role->setRelation('permissions', new Collection([$grant]));
        $admin->setRelation('roles', new Collection($viaRole ? [$role] : []));
        $admin->setRelation('permissions', new Collection($viaRole ? [] : [$grant]));
        $this->actingAs($admin, 'sanctum');
    }

    private function notice(int $id, string $type = 'App\\Notifications\\NewOrder', string $owner = 'App\\Models\\Admin'): ConxDatabaseNotification
    {
        return ConxDatabaseNotification::create([
            'type' => $type,
            'notifiable_type' => $owner,
            'notifiable_id' => $id,
            'data' => ['title' => 'Test notice'],
        ]);
    }

    public function test_notification_endpoints_require_authentication(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $this->postJson('/api/notifications/mark-as-read')->assertUnauthorized();
        $this->postJson('/api/notification-devices')->assertUnauthorized();
        $this->postJson('/api/notification-devices/disable')->assertUnauthorized();
    }

    public function test_invalid_device_metadata_cannot_displace_an_existing_device(): void
    {
        $this->signIn(7, 'orders placed');
        $this->postJson('/api/notification-devices', ['device_id' => 'shared'])->assertOk();
        $this->signIn(8, 'order delivery');
        $this->postJson('/api/notification-devices', ['device_id' => 'shared', 'browser_version' => str_repeat('x', 51)])
            ->assertUnprocessable()->assertJsonValidationErrors('browser_version');
        $this->assertDatabaseHas('Conx_Notification_Devices_T', ['User_Id' => 7, 'Is_Enabled' => true]);
        $this->assertDatabaseCount('Conx_Notification_Devices_T', 1);
    }

    #[TestWith(['orders', null])]
    #[TestWith(['vendor orders', 0])]
    #[TestWith(['order packaging', null])]
    #[TestWith(['orders placed', 1])]
    public function test_ineligible_admin_can_only_read_and_mark_unrelated_notices(string $permission, ?int $blocked): void
    {
        $this->signIn(7, $permission, $blocked);
        $other = $this->notice(7, 'App\\Notifications\\Support');
        $order = $this->notice(7);

        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
        $this->postJson('/api/notifications/mark-as-read')->assertOk();
        $this->assertNotNull($other->fresh()->read_at);
        $this->assertNull($order->fresh()->read_at);

        $this->postJson('/api/notification-devices', ['device_id' => 'browser'])->assertForbidden();
        $this->assertDatabaseCount('Conx_Notification_Devices_T', 0);
    }

    #[TestWith(['orders placed', false])]
    #[TestWith(['order delivery', true])]
    public function test_order_readers_receive_only_their_own_notices_and_interest(string $permission, bool $viaRole): void
    {
        $this->signIn(7, $permission, 0, $viaRole);
        $own = $this->notice(7);
        $anotherAdmin = $this->notice(8);
        $anotherModel = $this->notice(7, owner: 'App\\Models\\Customer');

        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id);
        $this->postJson('/api/notifications/mark-as-read')->assertOk();
        $this->assertNotNull($own->fresh()->read_at);
        $this->assertNull($anotherAdmin->fresh()->read_at);
        $this->assertNull($anotherModel->fresh()->read_at);

        $this->postJson('/api/notification-devices', ['device_id' => 'browser', 'user_id' => 8])
            ->assertOk()->assertJsonPath('interest', 'admin-orders-'.hash('sha256', '7:browser'));
        $this->assertDatabaseHas('Conx_Notification_Devices_T', ['User_Id' => 7, 'Beams_Device_Id' => 'browser', 'Is_Enabled' => true]);
    }

    public function test_reassigning_a_browser_disables_the_previous_owner_but_preserves_other_devices_and_revoked_cleanup(): void
    {
        $this->signIn(7, 'orders placed');
        $this->postJson('/api/notification-devices', ['device_id' => 'shared'])->assertOk();
        $this->postJson('/api/notification-devices', ['device_id' => 'personal'])->assertOk();

        $this->signIn(8, 'order delivery');
        $response = $this->postJson('/api/notification-devices', ['device_id' => 'shared'])->assertOk();
        $this->postJson('/api/notification-devices', ['device_id' => 'shared'])
            ->assertOk()->assertJsonPath('id', $response->json('id'))
            ->assertJsonPath('interest', 'admin-orders-'.hash('sha256', '8:shared'));
        $this->assertDatabaseCount('Conx_Notification_Devices_T', 3);
        $this->assertDatabaseHas('Conx_Notification_Devices_T', ['User_Id' => 7, 'Beams_Device_Id' => 'shared', 'Is_Enabled' => false]);
        $this->assertDatabaseHas('Conx_Notification_Devices_T', ['User_Id' => 7, 'Beams_Device_Id' => 'personal', 'Is_Enabled' => true]);

        $this->signIn(7, 'dashboard');
        $this->postJson('/api/notification-devices/disable', ['device_id' => 'shared'])->assertOk();
        $this->assertDatabaseHas('Conx_Notification_Devices_T', ['User_Id' => 8, 'Is_Enabled' => true]);
        $this->signIn(8, 'dashboard');
        $this->postJson('/api/notification-devices/disable', ['device_id' => 'shared'])->assertOk();
        $this->assertDatabaseHas('Conx_Notification_Devices_T', ['User_Id' => 8, 'Is_Enabled' => false]);
    }
}
