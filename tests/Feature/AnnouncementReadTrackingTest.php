<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnnouncementReadTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_announcements_clears_unread_count_and_new_announcement_increments_it(): void
    {
        $manager = User::factory()->create(['role_id' => 2]);
        $customer = User::factory()->create(['role_id' => 6]);

        // Manager posts an announcement visible to everyone (target_role_id = null)
        $post1 = $this->actingAs($manager)->postJson('/manager/announcements', [
            'title'       => 'Scheduled Maintenance Window',
            'message'     => 'System notice for all users.',
            'target_role' => 'All Staff & Customers',
        ]);
        $post1->assertStatus(201);

        // Manager who posted it already has it marked read (0 unread)
        $mgrDash = $this->actingAs($manager)->getJson('/manager/dashboard/data');
        $mgrDash->assertStatus(200);
        $this->assertSame(0, $mgrDash->json('stats.announcements'));

        // Customer has 1 unread announcement before opening Announcements tab
        $custDashBefore = $this->actingAs($customer)->getJson('/customer/dashboard/data');
        $custDashBefore->assertStatus(200);
        $this->assertSame(1, $custDashBefore->json('stats.announcements'));

        // Customer opens Announcements tab -> marks visible announcements as read
        $custAnnouncements = $this->actingAs($customer)->getJson('/customer/announcements');
        $custAnnouncements->assertStatus(200);

        // Customer unread announcement count drops to 0 (badge disappears)
        $custDashAfterRead = $this->actingAs($customer)->getJson('/customer/dashboard/data');
        $custDashAfterRead->assertStatus(200);
        $this->assertSame(0, $custDashAfterRead->json('stats.announcements'));

        // Manager posts a second announcement
        $post2 = $this->actingAs($manager)->postJson('/manager/announcements', [
            'title'       => 'Holiday Schedule Update',
            'message'     => 'New schedule posted.',
            'target_role' => 'All Staff & Customers',
        ]);
        $post2->assertStatus(201);

        // Customer unread count increments by +1 (1 unread)
        $custDashAfterNew = $this->actingAs($customer)->getJson('/customer/dashboard/data');
        $custDashAfterNew->assertStatus(200);
        $this->assertSame(1, $custDashAfterNew->json('stats.announcements'));

        // Direct DB verification of announcement_reads rows
        $this->assertSame(1, DB::table('announcement_reads')->where('user_id', $customer->user_id)->count());
    }
}
