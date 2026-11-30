<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClearInboxMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_and_employees_can_clear_their_own_inbox_without_affecting_others(): void
    {
        $superAdmin = User::factory()->create(['role_id' => 1]);
        $technician = User::factory()->create(['role_id' => 5]);
        $customer = User::factory()->create(['role_id' => 6]);

        // Technician sends a broadcast message visible to all employees
        $send1 = $this->actingAs($technician)->postJson('/topbar/messages', [
            'subject' => 'Field Update',
            'body'    => 'Compressor check completed.',
        ]);
        $send1->assertStatus(200);

        // Super Admin sees the message before clearing
        $saBefore = $this->actingAs($superAdmin)->getJson('/topbar/widgets');
        $saBefore->assertStatus(200);
        $this->assertNotEmpty($saBefore->json('messages'));

        // Super Admin clears inbox
        $clearRes = $this->actingAs($superAdmin)->postJson('/topbar/messages/clear');
        $clearRes->assertStatus(200)
            ->assertJson([
                'status'                => 'ok',
                'messages'              => [],
                'unread_messages_count' => 0,
            ]);

        // Super Admin inbox remains empty on subsequent widget fetch (no re-seeding)
        $saAfter = $this->actingAs($superAdmin)->getJson('/topbar/widgets');
        $saAfter->assertStatus(200);
        $this->assertSame([], $saAfter->json('messages'));
        $this->assertSame(0, $saAfter->json('unread_messages_count'));

        // Technician's inbox is unaffected
        $techAfter = $this->actingAs($technician)->getJson('/topbar/widgets');
        $techAfter->assertStatus(200);
        $this->assertNotEmpty($techAfter->json('messages'));

        // New message sent after clearing appears in Super Admin's inbox
        $send2 = $this->actingAs($technician)->postJson('/topbar/messages', [
            'recipient_id' => $superAdmin->user_id,
            'subject'      => 'Follow-up Note',
            'body'         => 'New message after inbox clear.',
        ]);
        $send2->assertStatus(200);

        $saNewMsg = $this->actingAs($superAdmin)->getJson('/topbar/widgets');
        $saNewMsg->assertStatus(200);
        $this->assertCount(1, $saNewMsg->json('messages'));
        $this->assertSame('Follow-up Note', $saNewMsg->json('messages.0.subject'));

        // Customers are forbidden from clearing employee inbox
        $this->actingAs($customer)
            ->postJson('/topbar/messages/clear')
            ->assertStatus(403);
    }
}
