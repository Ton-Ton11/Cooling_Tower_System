<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use DatabaseTransactions;

    protected function makeUser(int $roleId, array $overrides = []): User
    {
        $suffix = Str::lower(Str::random(6));

        return User::create(array_merge([
            'role_id' => $roleId,
            'given_name' => 'Test',
            'last_name' => 'User' . $roleId . $suffix,
            'birthdate' => '1990-01-01',
            'sex' => 'Male',
            'address' => '123 Test Street, Makati City',
            'contact_number' => '0917000' . random_int(1000, 9999),
            'email' => "notif_test_{$roleId}_{$suffix}@coolingtower.test",
            'password' => bcrypt('password'),
            'is_active' => true,
            'email_verified_at' => now(),
        ], $overrides));
    }

    public function test_all_seven_roles_receive_structured_notifications(): void
    {
        foreach ([1, 2, 3, 4, 5, 6, 7] as $roleId) {
            $user = $this->makeUser($roleId);

            $response = $this->actingAs($user)->getJson('/topbar/widgets');
            $response->assertOk()
                ->assertJsonStructure([
                    'notifications',
                    'unread_notifications_count',
                ]);

            foreach ($response->json('notifications') as $item) {
                $this->assertArrayHasKey('id', $item);
                $this->assertArrayHasKey('category', $item);
                $this->assertArrayHasKey('title', $item);
                $this->assertArrayHasKey('message', $item);
                $this->assertArrayHasKey('time_ago', $item);
                $this->assertArrayHasKey('date_group', $item);
                $this->assertArrayHasKey('unread', $item);
            }
        }
    }

    public function test_announcement_audience_targeting_for_roles_and_specific_users(): void
    {
        $manager = $this->makeUser(2, ['given_name' => 'Elena', 'last_name' => 'Reyes']);
        $technician = $this->makeUser(5, ['given_name' => 'Marco', 'last_name' => 'Cruz']);
        $otherTech = $this->makeUser(5, ['given_name' => 'Leo', 'last_name' => 'Diaz']);
        $customer = $this->makeUser(6, ['given_name' => 'Ana', 'last_name' => 'Lim']);

        // 1. Role-targeted announcement (Manager + Technician only)
        $this->actingAs($manager)->postJson('/manager/announcements', [
            'title' => 'Tech Briefing Only',
            'message' => 'Safety gear check at 8 AM.',
            'audience_type' => 'roles',
            'target_role_ids' => [2, 5],
        ])->assertCreated();

        // Technician sees it with sender info & initials
        $techRes = $this->actingAs($technician)->getJson('/topbar/widgets')->assertOk();
        $techTitles = collect($techRes->json('notifications'))->pluck('title')->all();
        $this->assertContains('Tech Briefing Only', $techTitles);

        $briefing = collect($techRes->json('notifications'))->firstWhere('title', 'Tech Briefing Only');
        $this->assertSame('Announcements', $briefing['category']);
        $this->assertSame('Elena Reyes', $briefing['sender_name']);
        $this->assertSame('Manager', $briefing['sender_role']);
        $this->assertSame('ER', $briefing['sender_initials']);
        $this->assertTrue($briefing['is_user_generated']);

        // Customer does NOT see role-targeted announcement for [2, 5]
        $custRes = $this->actingAs($customer)->getJson('/topbar/widgets')->assertOk();
        $custTitles = collect($custRes->json('notifications'))->pluck('title')->all();
        $this->assertNotContains('Tech Briefing Only', $custTitles);

        // 2. Specific-user targeted announcement (only $technician, not $otherTech)
        $this->actingAs($manager)->postJson('/manager/announcements', [
            'title' => 'Private Assignment Note',
            'message' => 'Please bring the manifold gauge set.',
            'audience_type' => 'users',
            'target_user_ids' => [$technician->user_id],
        ])->assertCreated();

        $techRes2 = $this->actingAs($technician)->getJson('/topbar/widgets')->assertOk();
        $this->assertContains('Private Assignment Note', collect($techRes2->json('notifications'))->pluck('title')->all());

        $otherTechRes = $this->actingAs($otherTech)->getJson('/topbar/widgets')->assertOk();
        $this->assertNotContains('Private Assignment Note', collect($otherTechRes->json('notifications'))->pluck('title')->all());
    }

    public function test_mark_one_read_mark_all_read_and_delete_are_isolated_per_user(): void
    {
        $manager = $this->makeUser(2);
        $userA = $this->makeUser(5);
        $userB = $this->makeUser(5);

        $annId = DB::table('announcements')->insertGetId([
            'created_by' => $manager->user_id,
            'title' => 'Shared Operations Memo',
            'message' => 'Check tools before dispatch.',
            'target_role_id' => null,
            'audience_type' => 'all',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $notifKey = 'ann_' . $annId;

        // User A marks one as read
        $this->actingAs($userA)->postJson('/topbar/notifications/mark-one-read', [
            'id' => $notifKey,
        ])->assertOk();

        $resA = $this->actingAs($userA)->getJson('/topbar/widgets')->assertOk();
        $itemA = collect($resA->json('notifications'))->firstWhere('id', $notifKey);
        $this->assertNotNull($itemA);
        $this->assertFalse($itemA['unread']);

        // User B still sees it as unread
        $resB = $this->actingAs($userB)->getJson('/topbar/widgets')->assertOk();
        $itemB = collect($resB->json('notifications'))->firstWhere('id', $notifKey);
        $this->assertNotNull($itemB);
        $this->assertTrue($itemB['unread']);

        // User A deletes it -> gone for User A, still present for User B
        $this->actingAs($userA)->postJson('/topbar/notifications/delete', [
            'id' => $notifKey,
        ])->assertOk();

        $resAAfterDelete = $this->actingAs($userA)->getJson('/topbar/widgets')->assertOk();
        $this->assertNull(collect($resAAfterDelete->json('notifications'))->firstWhere('id', $notifKey));

        $resBAfterDelete = $this->actingAs($userB)->getJson('/topbar/widgets')->assertOk();
        $this->assertNotNull(collect($resBAfterDelete->json('notifications'))->firstWhere('id', $notifKey));

        // User B marks all as read
        $this->actingAs($userB)->postJson('/topbar/notifications/mark-read')->assertOk();
        $resBReadAll = $this->actingAs($userB)->getJson('/topbar/widgets')->assertOk();
        $this->assertSame(0, $resBReadAll->json('unread_notifications_count'));
    }

    public function test_customer_cannot_fetch_staff_announcement_recipients(): void
    {
        $customer = $this->makeUser(6);
        $this->actingAs($customer)
            ->getJson('/topbar/announcement-recipients')
            ->assertForbidden();
    }
}
