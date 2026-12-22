<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\WatzapService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class OmniInboxChatMediaTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create([
            'role' => 'admin',
        ]);

        // Mock WatzapService so real HTTP calls to external WatZap are not made during testing
        $mockWatzap = $this->createMock(WatzapService::class);
        $mockWatzap->method('sendMessage')->willReturn([
            'success' => true,
            'message' => 'Message sent',
            'status' => '200',
            'data' => [],
            'raw' => '',
        ]);
        $mockWatzap->method('sendImage')->willReturn([
            'success' => true,
            'message' => 'Image sent',
            'status' => '200',
            'data' => [],
            'raw' => '',
        ]);
        $mockWatzap->method('sendFile')->willReturn([
            'success' => true,
            'message' => 'File sent',
            'status' => '200',
            'data' => [],
            'raw' => '',
        ]);
        $mockWatzap->method('sendOmnichannel')->willReturn([
            'success' => true,
            'message' => 'Message sent',
            'status' => '200',
            'source' => 'WAHA',
            'message_id' => 'msg_mock_123',
            'data' => [],
            'raw' => '',
        ]);
        $mockWatzap->method('resolvePhoneOrLid')->willReturnArgument(0);
        $mockWatzap->method('getBaileysApiKey')->willReturn('dcms2026');
        $mockWatzap->method('getDeviceStatus')->willReturn([
            'configured' => true,
            'status' => 'Online',
            'online' => true,
            'phone' => '6285111426699',
            'account_name' => 'PIC CRM',
            'package' => 'WatZap Premium',
        ]);

        $this->app->instance(WatzapService::class, $mockWatzap);
    }

    public function test_can_send_text_chat(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/watzap-send', [
            'phone' => '081234567890',
            'message' => 'Halo ini pesan teks follow up.',
        ]);

        $response->assertOk();
        $response->assertJson([
            'success' => true,
            'entry' => [
                'phone' => '081234567890',
                'message' => 'Halo ini pesan teks follow up.',
                'direction' => 'outbound',
            ],
        ]);
    }

    public function test_can_send_image_chat(): void
    {
        $image = UploadedFile::fake()->image('promo_gadget.jpg', 600, 600);

        $response = $this->actingAs($this->user)->post('/api/watzap-send', [
            'phone' => '081234567890',
            'message' => 'Silakan cek brosur promo berikut kak!',
            'file' => $image,
        ]);

        $response->assertOk();
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertEquals('image', $data['entry']['media_type']);
        $this->assertStringContainsString('/media/broadcasts/', $data['entry']['media_url']);
    }

    public function test_can_send_document_file_chat(): void
    {
        $doc = UploadedFile::fake()->create('surat_penawaran.pdf', 120, 'application/pdf');

        $response = $this->actingAs($this->user)->post('/api/watzap-send', [
            'phone' => '081234567890',
            'message' => 'Berikut file penawaran resmi dari kami.',
            'file' => $doc,
        ]);

        $response->assertOk();
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertEquals('document', $data['entry']['media_type']);
        $this->assertEquals('surat_penawaran.pdf', $data['entry']['filename']);
        $this->assertStringContainsString('/media/broadcasts/', $data['entry']['media_url']);
    }

    public function test_can_receive_webhook_and_poll_messages(): void
    {
        // 1. Post simulated inbound webhook
        $postRes = $this->postJson('/api/watzap-webhook', [
            'phone_no' => '081234567890',
            'message' => 'Terima kasih infonya, saya mau ambil barangnya.',
            'sender_name' => 'Budi Santoso',
        ]);

        $postRes->assertOk();
        $postRes->assertJson([
            'status' => '200',
            'message' => 'Webhook received',
        ]);

        // 2. Poll messages via GET
        $getRes = $this->getJson('/api/watzap-webhook');
        $getRes->assertOk();
        $data = $getRes->json();
        $this->assertTrue($data['success']);
        $this->assertNotEmpty($data['messages']);

        $latest = end($data['messages']);
        $this->assertEquals('inbound', $latest['direction']);
        $this->assertEquals('081234567890', $latest['phone']);
    }

    public function test_can_simulate_receive_with_document_file(): void
    {
        $doc = UploadedFile::fake()->create('bukti_transfer.pdf', 50, 'application/pdf');

        $response = $this->actingAs($this->user)->post('/api/watzap-simulate-receive', [
            'phone' => '081234567890',
            'message' => 'Ini bukti transfer dp saya kak.',
            'sender_name' => 'Customer Budi',
            'file' => $doc,
        ]);

        $response->assertOk();
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertEquals('document', $data['entry']['media_type']);
        $this->assertEquals('bukti_transfer.pdf', $data['entry']['filename']);
        $this->assertEquals('inbound', $data['entry']['direction']);
    }

    public function test_can_get_watzap_gateway_status(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/watzap-status');
        $response->assertOk();
        $data = $response->json();
        $this->assertArrayHasKey('configured', $data);
        $this->assertArrayHasKey('online', $data);
        $this->assertArrayHasKey('status', $data);
    }

    public function test_can_send_chat_with_quoted_reply(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/watzap-send', [
            'phone' => '081234567890',
            'message' => 'Ini jawaban konfirmasi pesan sebelumnya.',
            'replyTo' => [
                'id' => 'msg_inbound_999',
                'senderName' => 'Budi Santoso',
                'text' => 'Berapa harga promonya kak?',
            ],
        ]);

        $response->assertOk();
        $data = $response->json();
        $this->assertTrue($data['success']);
        $this->assertNotNull($data['entry']['reply_to']);
        $this->assertEquals('msg_inbound_999', $data['entry']['reply_to']['id']);
    }

    public function test_can_resolve_and_fetch_omni_chat_status(): void
    {
        // 1. Mark as resolved
        $postRes = $this->actingAs($this->user)->postJson('/api/omni-resolve', [
            'phone' => '6281234567890',
            'is_resolved' => true,
        ]);
        $postRes->assertOk();
        $this->assertTrue($postRes->json('success'));
        $this->assertTrue($postRes->json('is_resolved'));

        // 2. Fetch resolved statuses
        $getRes = $this->actingAs($this->user)->getJson('/api/omni-resolve');
        $getRes->assertOk();
        $this->assertTrue($getRes->json('success'));
        $resolvedMap = $getRes->json('resolvedChats');
        $this->assertArrayHasKey('6281234567890', $resolvedMap);
        $this->assertTrue($resolvedMap['6281234567890']['isResolved']);
    }

    public function test_can_receive_waha_webhook_payload(): void
    {
        $payload = [
            'event' => 'message',
            'session' => 'default',
            'payload' => [
                'id' => 'false_6281234567890@c.us_3EB0123456789',
                'from' => '6281234567890@c.us',
                'body' => 'Halo dari WhatsApp via WAHA VPS',
                'timestamp' => time(),
                '_data' => [
                    'notifyName' => 'Pelanggan Setia',
                ],
            ],
        ];

        $res = $this->postJson('/api/watzap-webhook', $payload);
        $res->assertOk();
        $this->assertEquals('200', $res->json('status'));

        // Poll messages to verify entry
        $poll = $this->getJson('/api/watzap-webhook');
        $poll->assertOk();
        $messages = $poll->json('messages');
        $this->assertNotEmpty($messages);
        $found = collect($messages)->firstWhere('phone', '6281234567890');
        $this->assertNotNull($found);
        $this->assertEquals('Halo dari WhatsApp via WAHA VPS', $found['message']);
    }

    public function test_baileys_inbound_base64_media_is_persisted_to_broadcast_media(): void
    {
        $pngBase64 = base64_encode("\x89PNG\r\n\x1a\nfake-png-content");

        $payload = [
            'event' => 'message',
            'session' => 'default',
            'payload' => [
                'id' => 'baileys_media_img_'.uniqid(),
                'from' => '6281277778888@s.whatsapp.net',
                'to' => '6285111426699@s.whatsapp.net',
                'fromMe' => false,
                'body' => 'Bukti transaksi dari PIC',
                'hasMedia' => true,
                'mediaType' => 'image',
                'media' => [
                    'base64' => $pngBase64,
                    'mimetype' => 'image/png',
                    'filename' => 'bukti_pic.png',
                ],
                'timestamp' => time(),
                'pushname' => 'PIC Banjarmasin',
            ],
        ];

        $res = $this->postJson('/api/watzap-webhook', $payload);
        $res->assertOk();

        $entry = $res->json('entry');
        $this->assertStringContainsString('/media/broadcasts/', (string) ($entry['media_url'] ?? ''));
        $this->assertStringNotContainsString('/api/watzap-media', (string) ($entry['media_url'] ?? ''));
        $this->assertEquals('bukti_pic.png', $entry['filename'] ?? null);
    }

    public function test_deleted_broadcast_chat_is_not_resurrected_and_resolved_chats_included_in_poll(): void
    {
        $targetPhone = '6281299990001';
        \App\Models\BroadcastReport::create([
            'user_id' => $this->user->id,
            'phone_number' => $targetPhone,
            'channel' => 'whatsapp',
            'message' => 'Promo spesial Gadgetmart untuk Anda',
            'status' => 'sent',
            'sent_at' => now()->subMinutes(5),
        ]);

        // Delete the chat via omni-delete-chats
        $delRes = $this->actingAs($this->user)->postJson('/api/omni-delete-chats', [
            'phones' => [$targetPhone],
        ]);
        $delRes->assertOk()->assertJson(['success' => true]);

        // Also mark another phone resolved to check resolvedChats in poll response
        $this->actingAs($this->user)->postJson('/api/omni-resolve', [
            'phone' => '6281299990002',
            'is_resolved' => true,
        ])->assertOk();

        cache()->forget('broadcast_inbox_sync_ts');

        $poll = $this->actingAs($this->user)->getJson('/api/watzap-webhook');
        $poll->assertOk();

        $deletedStillPresent = collect($poll->json('messages') ?? [])->firstWhere('phone', $targetPhone);
        $this->assertNull($deletedStillPresent, 'Deleted broadcast chat must not be resurrected by BroadcastReport sync.');

        $resolvedChats = $poll->json('resolvedChats') ?? [];
        $this->assertArrayHasKey('6281299990002', $resolvedChats);
        $this->assertTrue($resolvedChats['6281299990002']['isResolved']);

        @unlink(public_path('workspace-sosmed/omni_deleted_phones.json'));
    }

    public function test_guest_user_cannot_mutate_inbox_endpoints(): void
    {
        $guest = User::factory()->create(['role' => 'guest']);

        $this->actingAs($guest)->postJson('/api/watzap-send', [
            'phone' => '6281234567890',
            'message' => 'Test guest send',
        ])->assertForbidden();

        $this->actingAs($guest)->postJson('/api/omni-resolve', [
            'phone' => '6281234567890',
            'is_resolved' => true,
        ])->assertForbidden();

        $this->actingAs($guest)->postJson('/api/omni-delete-chats', [
            'phones' => ['6281234567890'],
        ])->assertForbidden();

        $this->actingAs($guest)->postJson('/api/watzap-simulate-receive', [
            'phone' => '6281234567890',
            'message' => 'Test',
        ])->assertForbidden();
    }

    public function test_baileys_session_supports_incremental_merge_and_deletion(): void
    {
        $headers = ['X-Api-Key' => 'dcms2026'];

        // 1. Incremental without existing DB snapshot must ask for full_sync_required
        $emptyInc = $this->postJson('/api/baileys-session?session=default', [
            'incremental' => true,
            'session' => ['pre-key-1.json' => '{"k":1}'],
        ], $headers);
        $emptyInc->assertStatus(422)->assertJson(['full_sync_required' => true]);

        // 2. Full initial upload succeeds
        $this->postJson('/api/baileys-session?session=default', [
            'incremental' => false,
            'session' => [
                'creds.json' => '{"me":"62851"}',
                'pre-key-1.json' => '{"k":1}',
                'session-old.json' => '{"s":1}',
            ],
        ], $headers)->assertOk()->assertJson(['success' => true, 'count' => 3]);

        // 3. Incremental update modifies 1 key, adds 1 key, and prunes 1 old key without losing creds.json
        $this->postJson('/api/baileys-session?session=default', [
            'incremental' => true,
            'session' => [
                'pre-key-1.json' => '{"k":2}',
                'sender-key-2.json' => '{"sk":2}',
            ],
            'deleted' => ['session-old.json', 'creds.json'], // creds.json must be protected from delete
        ], $headers)->assertOk()->assertJson([
            'success' => true,
            'incremental' => true,
            'updated_count' => 2,
            'count' => 3,
        ]);

        // 4. Verify restored snapshot merges properly
        $restored = $this->getJson('/api/baileys-session?session=default', $headers)
            ->assertOk()
            ->json('session');
        $this->assertEquals('{"me":"62851"}', $restored['creds.json']);
        $this->assertEquals('{"k":2}', $restored['pre-key-1.json']);
        $this->assertEquals('{"sk":2}', $restored['sender-key-2.json']);
        $this->assertArrayNotHasKey('session-old.json', $restored);
    }
}
