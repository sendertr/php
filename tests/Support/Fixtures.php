<?php

declare(strict_types=1);

namespace SenderTR\Tests\Support;

/**
 * Response payloads shaped like the response schemas of spec v1.11.0.
 */
final class Fixtures
{
    public const string AT = '2026-11-10T14:05:10+03:00';

    /**
     * @return array<string, mixed>
     */
    public static function sendAccepted(): array
    {
        return [
            'success' => true,
            'id' => 'msg_01K6Q0A3ZK8Y1C2D3E4F5G6H7J',
            'message_id' => '8f3c0c1e-0d1f-4c55-9a2b-1f2e3d4c5b6a@kirtasiyedunyasi.example',
            'status' => 'queued',
            'priority' => 'normal',
            'expires_at' => '2026-11-11T14:05:10+03:00',
            'send_at' => '2026-11-10T15:00:00+03:00',
            'recipients' => [
                ['email' => 'ayse@example.com', 'role' => 'to', 'id' => 'msg_01K6Q0A3ZK8Y1C2D3E4F5G6H7J', 'message_id' => 'a@x', 'status' => 'queued'],
                ['email' => 'muhasebe@example.com', 'role' => 'cc', 'id' => null, 'message_id' => null, 'status' => 'skipped', 'reason' => 'suppressed'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function batchResponse(): array
    {
        return [
            'accepted' => 1,
            'rejected' => 1,
            'results' => [
                ['index' => 0, 'success' => true, 'id' => 'msg_1', 'message_id' => 'm1@x', 'status' => 'queued', 'priority' => 'normal', 'expires_at' => self::AT],
                ['index' => 1, 'success' => false, 'error' => 'validation_failed', 'message' => 'Geçersiz', 'fields' => ['to' => ['Geçersiz adres']]],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function message(): array
    {
        return [
            'id' => 'msg_1',
            'message_id' => 'm1@x',
            'to' => 'ayse@example.com',
            'from' => 'bildirim@kirtasiyedunyasi.example',
            'subject' => 'Siparişiniz alındı',
            'status' => 'delivered',
            'priority' => 'critical',
            'smtp_code' => 250,
            'smtp_response' => '250 2.0.0 OK',
            'error' => null,
            'bounce_side' => null,
            'bounce_reason' => null,
            'bounce_label' => null,
            'tags' => ['siparis'],
            'metadata' => ['order_id' => '1001'],
            'send_at' => null,
            'expires_at' => '2026-11-11T09:59:58+03:00',
            'sent_at' => '2026-11-10T10:00:00+03:00',
            'opened_at' => '2026-11-10T10:05:00+03:00',
            'clicked_at' => null,
            'created_at' => '2026-11-10T09:59:58+03:00',
            'events' => [
                ['event' => 'queued', 'at' => '2026-11-10T09:59:58+03:00', 'detail' => null, 'dsn_code' => null, 'server' => null],
                ['event' => 'delivered', 'at' => '2026-11-10T10:00:01+03:00', 'detail' => 'ok', 'dsn_code' => '2.0.0', 'server' => 'mx.example.com'],
                ['event' => 'rerouted', 'at' => '2026-11-10T10:00:02+03:00', 'detail' => null, 'dsn_code' => null, 'server' => null],
                ['event' => 'teleported', 'at' => null, 'detail' => null, 'dsn_code' => null, 'server' => null],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function template(): array
    {
        return [
            'key' => 'siparis-alindi',
            'name' => 'Sipariş alındı',
            'active_version' => 2,
            'subject' => 'Siparişiniz {{no}}',
            'html' => '<p>{{ad|Müşterimiz}}</p>',
            'text' => null,
            'from_email' => 'bildirim@kirtasiyedunyasi.example',
            'from_name' => 'Kırtasiye Dünyası',
            'reply_to' => null,
            'variables' => [['name' => 'no', 'default' => null], ['name' => 'ad', 'default' => 'Müşterimiz']],
            'versions' => [
                ['version' => 1, 'subject' => 'Sipariş', 'created_at' => '2026-11-01T10:00:00+03:00'],
                ['version' => 2, 'subject' => 'Siparişiniz {{no}}', 'created_at' => self::AT],
            ],
            'created_at' => '2026-11-01T10:00:00+03:00',
            'updated_at' => self::AT,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function stats(): array
    {
        return [
            'days' => 7,
            'from' => '2026-11-04',
            'to' => '2026-11-10',
            'transactional' => [
                'sent' => 200, 'delivered' => 197, 'bounced' => 3, 'complained' => 0, 'deferred' => 1, 'failed' => 2, 'opened' => 120, 'clicked' => 30,
                'rates' => ['delivery' => 98.5, 'bounce' => 1.5, 'complaint' => 0, 'open' => 60.9, 'click' => 15.2, 'ctor' => null],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contentCheck(): array
    {
        return [
            'score' => 82,
            'checks' => [['name' => 'subject_caps', 'passed' => false, 'score_impact' => -6.5, 'message' => 'Büyük harf', 'suggestion' => 'Küçük harf kullanın']],
            'warnings' => ['Konu çok uzun'],
            'suggestions' => ['Metin sürümü ekleyin'],
            'security' => ['score' => 0, 'reasons' => [], 'flag_at' => 40, 'block_new_account_at' => 60, 'block_established_at' => 80],
            'sender_domain' => ['domain' => 'kirtasiyedunyasi.example', 'registered_at' => '2020-01-01', 'is_young' => false],
            'would_block' => ['new_account' => false, 'established_account' => false, 'this_account' => null],
            'filtre' => ['motor' => 'spamassassin', 'puan' => 1.2, 'esik' => 5.0, 'durum' => 'iyi', 'bulgular' => [], 'iyiler' => [], 'ms' => 40],
            'note' => 'Bilgi amaçlıdır.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function verification(string $email = 'ayse@example.com'): array
    {
        return [
            'email' => $email, 'result' => 'catch_all', 'score' => 70, 'mx_found' => true, 'smtp_check' => true, 'smtp_message' => '250 OK',
            'is_disposable' => false, 'is_role_based' => false, 'is_catch_all' => true, 'is_spam_trap' => false,
            'kod' => 'catch_all', 'charged' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function account(): array
    {
        return [
            'account' => ['id' => 7, 'name' => 'Kırtasiye Dünyası', 'status' => 'active'],
            'credits' => [
                'balance' => 12500,
                'expires_at' => '2027-10-01T00:00:00+03:00',
                'lots' => [['source' => 'purchase', 'credits' => 10000, 'remaining' => 9500, 'granted_at' => '01.10.2026', 'expires_at' => '2027-10-01T00:00:00+03:00']],
            ],
            'sending_domains' => ['kirtasiyedunyasi.example'],
            'abilities' => ['send', 'templates'],
            'plan' => ['code' => 'free', 'name' => 'Ücretsiz'],
            'limits' => ['transactional_daily' => 1000, 'transactional_monthly' => null],
            'usage' => ['transactional_today' => 120, 'transactional_this_month' => 2450],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function suppression(): array
    {
        return [
            'email' => 'ayse@example.com', 'reason' => 'hard_bounce', 'reason_label' => 'Kalıcı geri dönme', 'blocks_transactional' => true,
            'source' => 'sikayet', 'source_label' => 'Şikâyet', 'source_stream' => 'marketing', 'source_campaign_id' => 12, 'note' => null,
            'created_at' => '2026-11-01T10:00:00+03:00', 'expires_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function removalRequest(): array
    {
        return [
            'id' => 31, 'email' => 'ayse@example.com', 'status' => 'pending', 'suppression_reason' => 'hard_bounce',
            'note' => 'Adres düzeltildi', 'decision_note' => null, 'created_at' => self::AT, 'decided_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function webhook(bool $withSecret = false): array
    {
        return [
            'id' => 5, 'url' => 'https://kirtasiyedunyasi.example/hooks/sendertr', 'events' => ['delivered', 'bounced'],
            'is_active' => true, 'created_at' => self::AT,
            'fail_count' => 2, 'last_triggered_at' => self::AT, 'created_via' => 'api',
        ] + ($withSecret ? ['secret' => str_repeat('ab', 32)] : []);
    }

    /**
     * @return array<string, mixed>
     */
    public static function domain(bool $verified = false): array
    {
        return [
            'id' => 12, 'domain' => 'magaza-ornek.com', 'verified' => $verified,
            'verified_at' => $verified ? self::AT : null, 'last_checked_at' => self::AT, 'created_at' => self::AT,
            'checks' => ['dkim' => $verified ? 'pass' : 'pending', 'dmarc' => $verified ? 'pass' : 'fail', 'spf' => 'pass', 'return_path' => $verified ? 'verified' : 'pending'],
            'return_path_required' => true,
            'young' => ['is_young' => true, 'until' => '2026-12-30', 'daily_cap' => 500],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function domainWithRecords(bool $verified = false): array
    {
        return self::domain($verified) + ['records' => [
            ['type' => 'TXT', 'host' => 'sendertr._domainkey.magaza-ornek.com', 'value' => 'v=DKIM1; k=rsa; p=MIIB', 'purpose' => 'DKIM', 'required' => true, 'action' => 'add', 'note' => null],
            ['type' => 'TXT', 'host' => '_dmarc.magaza-ornek.com', 'value' => 'v=DMARC1; p=none', 'purpose' => 'DMARC', 'required' => true, 'action' => 'update', 'note' => 'Mevcut kaydi degistirin.'],
            ['type' => 'CNAME', 'host' => 'bounce.magaza-ornek.com', 'value' => 'bounce.sendertr.com', 'purpose' => 'Return-Path', 'required' => true, 'action' => 'ok', 'note' => null],
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function webhookEvent(): array
    {
        return [
            'event' => 'bounced',
            'id' => 'evt_01K6PZ3Q9E8W2V7XJ4N0B5C8RD',
            'timestamp' => '2026-09-29T10:12:03+03:00',
            'data' => [
                'source' => 'transactional', 'message_id' => '3f9c2b1e@kirtasiyedunyasi.example', 'email' => 'ayse@example.com',
                'subject' => 'Siparişiniz alındı', 'tags' => ['siparis'], 'metadata' => ['order_id' => '1001'], 'dsn_code' => '5.1.1',
                'smtp_code' => '550', 'bounce_type' => 'hard', 'bounce_side' => 'recipient', 'bounce_reason' => 'user_unknown',
                'bounce_label' => 'Alıcı adresi yok', 'error_message' => 'user unknown', 'timestamp' => '2026-09-29T10:12:03+03:00',
                'error' => 'recipient_suppressed', 'route' => 'smtp', 'smtp_message_id' => '<abc123@magaza-ornek.com>',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function contact(): array
    {
        return [
            'id' => 42, 'email' => 'ayse@example.com', 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'phone' => null, 'city' => 'İzmir',
            'status' => 'active', 'source' => 'api', 'custom_fields' => ['plan' => 'pro'], 'engagement_score' => 64,
            'verification_status' => 'valid', 'opt_in_status' => 'confirmed', 'consent_status' => 'onay', 'consent_source' => 'form',
            'consent_at' => '2026-10-01T09:00:00+03:00', 'consent_ref' => 'form:12', 'created_at' => '2026-10-01T09:00:00+03:00',
            'updated_at' => self::AT, 'lists' => [['id' => 3, 'name' => 'Bülten']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function mailingList(): array
    {
        return [
            'id' => 3, 'name' => 'Bülten', 'description' => null, 'is_tacir_list' => true, 'member_count' => 1250,
            'created_at' => '2026-10-01T09:00:00+03:00', 'updated_at' => self::AT,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function segment(): array
    {
        return [
            'id' => 9, 'name' => 'Aktif alıcılar', 'estimated_count' => 830, 'created_at' => '2026-10-01T09:00:00+03:00',
            'updated_at' => self::AT, 'rules' => [['field' => 'engagement_score', 'operator' => '>', 'value' => 50]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function campaign(): array
    {
        return [
            'id' => 12, 'name' => 'Kasım bülteni', 'subject' => 'Kasım fırsatları', 'from_email' => 'bulten@kirtasiyedunyasi.example',
            'from_name' => 'Kırtasiye Dünyası', 'message_type' => 'marketing', 'status' => 'completed', 'status_label' => 'Tamamlandı',
            'total_recipients' => 1250, 'sent_count' => 1248, 'scheduled_at' => null, 'started_at' => '2026-11-05T10:00:00+03:00',
            'completed_at' => '2026-11-05T10:20:00+03:00', 'created_at' => '2026-11-04T10:00:00+03:00', 'updated_at' => self::AT,
            'stats' => [
                'sent' => 1248, 'delivered' => 1230, 'opens' => 900, 'unique_opens' => 610, 'clicks' => 120, 'unique_clicks' => 98,
                'bounces_hard' => 10, 'bounces_soft' => 8, 'complaints' => 1, 'unsubscribes' => 4,
            ],
            'settings' => ['track_opens' => true],
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    public static function page(array $data, int $page = 1, int $lastPage = 1): array
    {
        return [
            'data' => [$data],
            'meta' => ['current_page' => $page, 'per_page' => 1, 'total' => $lastPage, 'last_page' => $lastPage, 'from' => $page, 'to' => $page],
        ];
    }
}
