<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Conversations\Models\Conversation;
use App\Modules\Conversations\Models\Message;
use App\Modules\Tenancy\Models\Organization;
use App\Modules\WhatsApp\Models\WhatsAppAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsCrossCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_cross_checks_excel_rows_by_phone_and_concatenated_name_scoped_to_organization(): void
    {
        $org = Organization::create([
            'name' => 'UNITEPC Test',
            'slug' => 'unitepc-test',
        ]);
        $otherOrg = Organization::create([
            'name' => 'Otra Org',
            'slug' => 'otra-org',
        ]);

        $user = User::factory()->create([
            'current_organization_id' => $org->id,
        ]);
        $org->users()->attach($user->id, [
            'id' => (string) \Illuminate\Support\Str::ulid(),
            'role' => 'owner',
        ]);

        $waLine = WhatsAppAccount::create([
            'organization_id' => $org->id,
            'name' => 'Whatsapp Ivirgarzama',
            'phone_number_id' => '59170000001',
            'verify_token' => 'tok1',
            'session_type' => 'qr_baileys',
            'status' => 'CONNECTED',
            'is_active' => true,
        ]);

        // 1. Exact phone match (+591 vs 8 digits)
        $c1 = Contact::create([
            'organization_id' => $org->id,
            'first_name' => 'lis',
            'phone' => '+59172731108',
            'status' => 'active',
        ]);
        $conv1 = Conversation::create([
            'organization_id' => $org->id,
            'contact_id' => $c1->id,
            'whatsapp_account_id' => $waLine->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => '2026-11-17 15:41:06',
        ]);
        Message::create([
            'organization_id' => $org->id,
            'conversation_id' => $conv1->id,
            'direction' => 'inbound',
            'body' => 'Hola info',
            'sent_at' => '2026-11-17 15:40:00',
        ]);
        Message::create([
            'organization_id' => $org->id,
            'conversation_id' => $conv1->id,
            'direction' => 'outbound',
            'body' => 'Con gusto',
            'sent_at' => '2026-11-17 15:41:06',
        ]);

        // 2. Different phone, concatenated name match ("alanessamuelvillca")
        $c2 = Contact::create([
            'organization_id' => $org->id,
            'first_name' => 'alanessamuelvillca',
            'phone' => '+59178316346',
            'status' => 'active',
        ]);
        $conv2 = Conversation::create([
            'organization_id' => $org->id,
            'contact_id' => $c2->id,
            'whatsapp_account_id' => $waLine->id,
            'channel' => 'whatsapp',
            'status' => 'open',
            'last_message_at' => '2026-11-30 21:39:09',
        ]);
        Message::create([
            'organization_id' => $org->id,
            'conversation_id' => $conv2->id,
            'direction' => 'inbound',
            'body' => 'Quiero inscribirme',
            'sent_at' => '2026-11-30 21:39:09',
        ]);

        // 3. Contact belonging to another org (must NOT match)
        Contact::create([
            'organization_id' => $otherOrg->id,
            'first_name' => 'Daniel Rios',
            'phone' => '+59168708545',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->postJson('/api/reports/cross-check', [
            'rows' => [
                ['row_index' => 0, 'phone' => '72731108', 'name' => 'LISBETH CORNEJO NOGALES'],
                ['row_index' => 1, 'phone' => '71015428', 'name' => 'SAMUEL VILLCA ALANES'],
                ['row_index' => 2, 'phone' => '68708545', 'name' => 'DANIEL RIOS MERIDA'],
            ],
        ]);

        $response->assertOk();
        $data = $response->json('data');

        $this->assertEquals(3, $data['summary']['total']);
        $this->assertEquals(2, $data['summary']['matched']);
        $this->assertEquals(1, $data['summary']['unmatched']);
        $this->assertEquals(66.7, $data['summary']['matched_pct']);

        $results = $data['results'];
        $this->assertTrue($results[0]['matched']);
        $this->assertEquals('phone', $results[0]['match_type']);
        $this->assertEquals('Whatsapp Ivirgarzama', $results[0]['primary_line']);
        $this->assertEquals(1, $results[0]['inbound_msgs']);
        $this->assertEquals(1, $results[0]['outbound_msgs']);

        $this->assertTrue($results[1]['matched']);
        $this->assertEquals('name', $results[1]['match_type']);
        $this->assertEquals('+59178316346', $results[1]['crm_phone']);

        $this->assertFalse($results[2]['matched']);
        $this->assertNull($results[2]['match_type']);
    }
}
