<?php

namespace Tests\Feature\System;

use App\Models\ConxDatabaseNotification;
use App\Models\SecurityPermission;
use App\Models\SecurityRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class AdminOrderNotificationsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'database.connections.sqlite.url' => null]);
        DB::purge('sqlite');
        (require database_path('migrations/2025_03_13_123350_create_notificaitons_table.php'))->up();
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

        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id)
            ->assertJsonPath('data.0.is_new_order', false);
        $this->postJson('/api/notifications/mark-as-read')->assertOk();
        $this->assertNotNull($other->fresh()->read_at);
        $this->assertNull($order->fresh()->read_at);
    }

    #[TestWith(['orders placed', false])]
    #[TestWith(['order delivery', true])]
    public function test_order_readers_receive_only_their_own_notices(string $permission, bool $viaRole): void
    {
        $this->signIn(7, $permission, 0, $viaRole);
        $own = $this->notice(7);
        $anotherAdmin = $this->notice(8);
        $anotherModel = $this->notice(7, owner: 'App\\Models\\Customer');

        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $own->id)
            ->assertJsonPath('data.0.is_new_order', true);
        $this->postJson('/api/notifications/mark-as-read')->assertOk();
        $this->assertNotNull($own->fresh()->read_at);
        $this->assertNull($anotherAdmin->fresh()->read_at);
        $this->assertNull($anotherModel->fresh()->read_at);
    }

    public function test_marking_a_snapshot_leaves_later_orders_and_other_accounts_untouched(): void
    {
        $this->signIn(7, 'orders placed');
        $shown = $this->notice(7);
        $later = $this->notice(7);
        $anotherAdmin = $this->notice(8);
        $anotherModel = $this->notice(7, owner: 'App\\Models\\Customer');
        $ids = [$shown->id, $anotherAdmin->id, $anotherModel->id];

        $this->postJson('/api/notifications/mark-as-read', ['ids' => $ids])->assertOk();
        $readAt = $shown->fresh()->read_at;
        $this->assertNotNull($readAt);
        $this->travel(1)->minute();
        $this->postJson('/api/notifications/mark-as-read', ['ids' => $ids])->assertOk();
        $this->assertEquals($readAt, $shown->fresh()->read_at);
        $this->assertNull($later->fresh()->read_at);
        $this->assertNull($anotherAdmin->fresh()->read_at);
        $this->assertNull($anotherModel->fresh()->read_at);
    }

    public function test_access_is_checked_again_when_marking_ids_after_order_permission_is_revoked(): void
    {
        $this->signIn(7, 'orders placed');
        $order = $this->notice(7);
        $other = $this->notice(7, 'App\\Notifications\\Support');
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(2, 'data');

        $this->signIn(7, 'dashboard');
        $this->postJson('/api/notifications/mark-as-read', ['ids' => [$order->id, $other->id]])->assertOk();
        $this->assertNull($order->fresh()->read_at);
        $this->assertNotNull($other->fresh()->read_at);
        $this->getJson('/api/notifications')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $other->id);
    }

    public function test_a_full_page_can_be_marked_without_marking_older_or_newer_notices(): void
    {
        $this->signIn(7, 'order delivery');
        $older = $this->notice(7);
        $this->travel(1)->minute();
        for ($i = 0; $i < 20; $i++) {
            $this->notice(7);
        }

        $page = $this->getJson('/api/notifications')->assertOk()->assertJsonCount(20, 'data');
        $newer = $this->notice(7);
        $this->postJson('/api/notifications/mark-as-read', ['ids' => array_column($page->json('data'), 'id')])->assertOk();

        $this->assertSame(20, ConxDatabaseNotification::query()->whereNotNull('read_at')->count());
        $this->assertNull($older->fresh()->read_at);
        $this->assertNull($newer->fresh()->read_at);
    }

    public function test_empty_or_invalid_ids_never_fall_back_to_marking_everything(): void
    {
        $this->signIn(7, 'orders placed');
        $own = $this->notice(7);

        $this->postJson('/api/notifications/mark-as-read', ['ids' => []])->assertOk();
        foreach ([null, $own->id, ['not-a-uuid'], array_fill(0, 21, $own->id)] as $ids) {
            $this->postJson('/api/notifications/mark-as-read', ['ids' => $ids])->assertUnprocessable();
        }
        $this->assertNull($own->fresh()->read_at);
    }
}
