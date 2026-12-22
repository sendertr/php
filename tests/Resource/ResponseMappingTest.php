<?php

declare(strict_types=1);

namespace SenderTR\Tests\Resource;

use PHPUnit\Framework\Attributes\Test;
use SenderTR\Enum\MessageEventType;
use SenderTR\Enum\MessageStatus;
use SenderTR\Message\SendRequest;
use SenderTR\Tests\Support\Fixtures;
use SenderTR\Tests\Support\SdkTestCase;

/**
 * Field-level mapping of the response schemas of spec v1.11.0 to the DTOs.
 */
final class ResponseMappingTest extends SdkTestCase
{
    #[Test]
    public function sendAccepted(): void
    {
        $this->mock->json(202, Fixtures::sendAccepted(), ['X-Request-Id' => 'req_send', 'Idempotent-Replayed' => 'true']);

        $response = $this->client()->messages()->send(new SendRequest(to: 'ayse@example.com', subject: 'S', text: 'T', cc: ['muhasebe@example.com']));

        self::assertTrue($response->success);
        self::assertSame('msg_01K6Q0A3ZK8Y1C2D3E4F5G6H7J', $response->id);
        self::assertSame('queued', $response->status);
        self::assertSame('normal', $response->priority);
        self::assertSame('2026-11-11T14:05:10+03:00', $response->expiresAt?->format(\DATE_ATOM));
        self::assertSame('2026-11-10T15:00:00+03:00', $response->sendAt?->format(\DATE_ATOM));
        self::assertSame('req_send', $response->requestId);
        self::assertTrue($response->replayed);
        self::assertCount(2, $response->recipients);
        self::assertSame('to', $response->recipients[0]->role);
        self::assertFalse($response->recipients[0]->isSkipped());
        self::assertSame('cc', $response->recipients[1]->role);
        self::assertNull($response->recipients[1]->id);
        self::assertTrue($response->recipients[1]->isSkipped());
        self::assertSame('suppressed', $response->recipients[1]->reason);
        self::assertSame(Fixtures::sendAccepted(), $response->raw);
    }

    #[Test]
    public function aResponseWithoutTheReplayedHeaderIsNotReplayed(): void
    {
        $this->mock->json(202, Fixtures::sendAccepted());

        self::assertFalse($this->client()->messages()->send(new SendRequest(to: 'a@example.com', subject: 'S', text: 'T'))->replayed);
    }

    #[Test]
    public function batchResponse(): void
    {
        $this->mock->json(200, Fixtures::batchResponse(), ['X-Request-Id' => 'req_b']);

        $batch = $this->client()->messages()->sendBatch([new SendRequest(to: 'a@example.com'), new SendRequest(to: 'bad')]);

        self::assertSame(1, $batch->accepted);
        self::assertSame(1, $batch->rejected);
        self::assertFalse($batch->replayed);
        self::assertSame('req_b', $batch->requestId);
        self::assertCount(2, $batch->results);
        [$ok, $failed] = $batch->results;
        self::assertTrue($ok->success);
        self::assertSame(0, $ok->index);
        self::assertSame('msg_1', $ok->id);
        self::assertSame(Fixtures::AT, $ok->expiresAt?->format(\DATE_ATOM));
        self::assertFalse($failed->success);
        self::assertSame(1, $failed->index);
        self::assertSame('validation_failed', $failed->error);
        self::assertSame('Geçersiz', $failed->message);
        self::assertSame(['to' => ['Geçersiz adres']], $failed->errors);
        self::assertSame([$failed], $batch->rejectedResults());

        // `fields` (the documented key) wins; `errors` is a fallback; a list of names (unsupported_in_batch) is not a field map.
        self::assertSame(['to' => ['x']], \SenderTR\Message\BatchResult::fromArray(['index' => 0, 'success' => false, 'errors' => ['to' => 'x']])->errors);
        self::assertSame([], \SenderTR\Message\BatchResult::fromArray(['index' => 0, 'success' => false, 'fields' => ['cc', 'bcc']])->errors);
    }

    #[Test]
    public function messageWithEvents(): void
    {
        $this->mock->json(200, Fixtures::message(), ['X-Request-Id' => 'req_m']);

        $message = $this->client()->messages()->get('msg_1');

        self::assertSame('msg_1', $message->id);
        self::assertSame('bildirim@kirtasiyedunyasi.example', $message->from);
        self::assertSame(MessageStatus::Delivered, $message->status);
        self::assertSame('delivered', $message->rawStatus);
        self::assertSame(250, $message->smtpCode);
        self::assertNull($message->error);
        self::assertSame(['siparis'], $message->tags);
        self::assertSame(['order_id' => '1001'], $message->metadata);
        self::assertSame('2026-11-10T10:00:00+03:00', $message->sentAt?->format(\DATE_ATOM));
        self::assertSame('2026-11-10T10:05:00+03:00', $message->openedAt?->format(\DATE_ATOM));
        self::assertNull($message->clickedAt);
        self::assertNull($message->sendAt);
        self::assertSame('2026-11-10T09:59:58+03:00', $message->createdAt?->format(\DATE_ATOM));
        self::assertSame('req_m', $message->requestId);
        self::assertCount(4, $message->events);
        self::assertSame(MessageEventType::Queued, $message->events[0]->event);
        self::assertSame(MessageEventType::Delivered, $message->events[1]->event);
        self::assertSame('2.0.0', $message->events[1]->dsnCode);
        self::assertSame('mx.example.com', $message->events[1]->server);
        self::assertSame(MessageEventType::Rerouted, $message->events[2]->event);
        self::assertNull($message->events[3]->event, 'Unknown event values are kept raw, not guessed.');
        self::assertSame('teleported', $message->events[3]->rawEvent);
        self::assertNull($message->events[3]->at);
    }

    #[Test]
    public function messageListMetaAndRetention(): void
    {
        $this->mock->json(200, [
            'data' => [Fixtures::message()],
            'meta' => ['current_page' => 1, 'per_page' => 1, 'total' => 4, 'last_page' => 4, 'from' => 1, 'to' => 1, 'retention_months' => 6],
        ]);

        $result = $this->client()->messages()->list();
        $meta = $result->meta();

        self::assertSame(MessageStatus::Delivered, $result->items()[0]->status);
        self::assertNotNull($meta);
        self::assertSame(1, $meta->from);
        self::assertSame(1, $meta->to);
        self::assertSame(4, $meta->lastPage);
        self::assertTrue($result->hasNextPage());
        self::assertStringContainsString('"retention_months":6', (string) json_encode($result->result()->payload));
    }

    #[Test]
    public function cancellationAndForget(): void
    {
        $this->mock->json(200, ['success' => true, 'id' => 'msg_1', 'message_id' => 'm1@x', 'status' => 'cancelled']);
        $this->mock->json(200, [
            'success' => true,
            'email' => 'ayse@example.com',
            'deleted' => ['delivery_logs' => 3, 'delivery_events' => 9, 'tracking_events' => null],
            'skipped_in_progress' => 1,
            'suppressed' => true,
            'retained' => ['suppression_list', 'traffic_logs_5651'],
            'message' => 'Silindi',
        ]);

        $client = $this->client();
        $cancel = $client->messages()->cancel('msg_1');
        $forget = $client->recipients()->forget('ayse@example.com');

        self::assertTrue($cancel->success);
        self::assertSame('msg_1', $cancel->id);
        self::assertSame('m1@x', $cancel->messageId);
        self::assertSame('cancelled', $cancel->status);
        self::assertSame(['delivery_logs' => 3, 'delivery_events' => 9, 'tracking_events' => null], $forget->deleted);
        self::assertSame(1, $forget->skippedInProgress);
        self::assertTrue($forget->suppressed);
        self::assertSame(['suppression_list', 'traffic_logs_5651'], $forget->retained);
        self::assertSame('Silindi', $forget->message);
    }

    #[Test]
    public function templates(): void
    {
        $this->mock->json(200, ['data' => Fixtures::template()]);
        $this->mock->json(200, ['data' => [['key' => 'a1', 'name' => 'A', 'active_version' => 3, 'updated_at' => Fixtures::AT]], 'meta' => ['total' => 1, 'limit' => 200]]);
        $this->mock->json(200, ['success' => true, 'deleted' => 'a1']);

        $client = $this->client();
        $template = $client->templates()->get('siparis-alindi');
        $list = $client->templates()->list();
        $deleted = $client->templates()->delete('a1');

        self::assertSame('siparis-alindi', $template->key);
        self::assertSame(2, $template->activeVersion);
        self::assertNull($template->text);
        self::assertSame('Kırtasiye Dünyası', $template->fromName);
        self::assertSame('no', $template->variables[0]->name);
        self::assertNull($template->variables[0]->defaultValue);
        self::assertSame('Müşterimiz', $template->variables[1]->defaultValue);
        self::assertSame(2, $template->versions[1]->version);
        self::assertSame(Fixtures::AT, $template->versions[1]->createdAt?->format(\DATE_ATOM));
        self::assertSame(Fixtures::AT, $template->updatedAt?->format(\DATE_ATOM));

        self::assertNull($list->meta(), 'GET /templates is not paginated.');
        self::assertFalse($list->hasNextPage());
        self::assertSame(3, $list->items()[0]->activeVersion);
        self::assertSame(['total' => 1, 'limit' => 200], $list->result()->get('meta'));

        self::assertTrue($deleted->deleted);
        self::assertSame('a1', $deleted->key);
        self::assertNull($deleted->id);
    }

    #[Test]
    public function contentCheckAndVerification(): void
    {
        $this->mock->json(200, Fixtures::contentCheck());
        $this->mock->json(200, Fixtures::verification());
        $this->mock->json(200, ['results' => [Fixtures::verification('a@example.com'), Fixtures::verification('b@example.com')]], ['X-Request-Id' => 'req_v']);

        $client = $this->client();
        $check = $client->checkContent(['subject' => 'S', 'text' => 'T']);
        $verification = $client->verify('ayse@example.com');
        $bulk = $client->verifyBulk(['a@example.com', 'b@example.com']);

        self::assertSame(82, $check->score);
        self::assertSame('subject_caps', $check->checks[0]->name);
        self::assertFalse($check->checks[0]->passed);
        self::assertSame(-6.5, $check->checks[0]->scoreImpact);
        self::assertSame('Küçük harf kullanın', $check->checks[0]->suggestion);
        self::assertSame(['Konu çok uzun'], $check->warnings);
        self::assertSame(['Metin sürümü ekleyin'], $check->suggestions);
        self::assertSame(60, $check->security['block_new_account_at'] ?? null);
        self::assertSame('kirtasiyedunyasi.example', $check->senderDomain['domain'] ?? null);
        self::assertArrayHasKey('this_account', $check->wouldBlock);
        self::assertNull($check->wouldBlock['this_account']);
        self::assertSame('iyi', $check->filter['durum'] ?? null);
        self::assertSame('Bilgi amaçlıdır.', $check->note);

        self::assertSame('catch_all', $verification->result);
        self::assertSame(70, $verification->score);
        self::assertTrue($verification->mxFound);
        self::assertTrue($verification->isCatchAll);
        self::assertFalse($verification->isSpamTrap);

        self::assertSame(['a@example.com', 'b@example.com'], array_map(static fn($r): ?string => $r->email, $bulk));
        self::assertSame('req_v', $bulk[1]->requestId);
    }

    #[Test]
    public function account(): void
    {
        $this->mock->json(200, ['data' => Fixtures::account()]);

        $account = $this->client()->account()->me();

        self::assertSame(7, $account->id);
        self::assertSame('Kırtasiye Dünyası', $account->name);
        self::assertSame('active', $account->status);
        self::assertSame(12500, $account->creditBalance);
        self::assertSame('2027-10-01T00:00:00+03:00', $account->creditsExpireAt?->format(\DATE_ATOM));
        self::assertSame('purchase', $account->creditLots[0]->source);
        self::assertSame(9500, $account->creditLots[0]->remaining);
        self::assertSame('01.10.2026', $account->creditLots[0]->grantedAt);
        self::assertSame(['kirtasiyedunyasi.example'], $account->sendingDomains);
        self::assertTrue($account->can('send'));
        self::assertFalse($account->can('verify'));

        $unrestricted = \SenderTR\Model\Account::fromArray(['abilities' => null] + Fixtures::account());
        self::assertNull($unrestricted->abilities);
        self::assertTrue($unrestricted->can('verify'));
    }

    #[Test]
    public function suppressionsAndRemovalRequests(): void
    {
        $this->mock->json(200, ['data' => Fixtures::suppression()]);
        $this->mock->json(201, ['data' => Fixtures::removalRequest()]);

        $client = $this->client();
        $suppression = $client->suppressions()->get('ayse@example.com');
        $request = $client->suppressions()->requestRemoval('ayse@example.com', 'Adres sahibi doğruladı');

        self::assertSame('hard_bounce', $suppression->reason);
        self::assertSame('Kalıcı geri dönme', $suppression->reasonLabel);
        self::assertTrue($suppression->blocksTransactional);
        self::assertNull($suppression->expiresAt);
        self::assertSame('sikayet', $suppression->source);
        self::assertSame(\SenderTR\Enum\SuppressionSource::Complaint, \SenderTR\Enum\SuppressionSource::tryFrom($suppression->source));
        self::assertSame('Şikâyet', $suppression->sourceLabel);
        self::assertSame('marketing', $suppression->sourceStream);
        self::assertSame(12, $suppression->sourceCampaignId);
        self::assertNull($suppression->note);
        self::assertNull($suppression->created);
        self::assertSame(31, $request->id);
        self::assertSame('pending', $request->status);
        self::assertSame('hard_bounce', $request->suppressionReason);
        self::assertSame('Adres düzeltildi', $request->note);
        self::assertNull($request->decidedAt);
        self::assertTrue($request->created);

        $this->mock->json(200, ['data' => Fixtures::removalRequest()]);
        self::assertFalse($client->suppressions()->requestRemoval('ayse@example.com', 'Adres sahibi doğruladı')->created, 'A pending request is returned with 200.');
    }

    #[Test]
    public function webhooks(): void
    {
        $this->mock->json(201, ['data' => Fixtures::webhook(true)]);
        $this->mock->json(200, ['data' => [Fixtures::webhook()]]);
        $this->mock->json(200, [Fixtures::webhookEvent()]);

        $client = $this->client();
        $created = $client->webhooks()->create('https://kirtasiyedunyasi.example/hooks/sendertr', ['delivered', 'bounced']);
        $list = $client->webhooks()->list();
        $sample = $client->webhooks()->sample();

        self::assertSame(5, $created->id);
        self::assertSame(['delivered', 'bounced'], $created->events);
        self::assertTrue($created->isActive);
        self::assertSame(str_repeat('ab', 32), $created->secret);
        self::assertNull($list->items()[0]->secret);
        self::assertNull($list->meta());
        self::assertRequest($this->mock->last(), 'GET', '/webhooks/sample');

        self::assertSame('bounced', $sample->event);
        self::assertSame('evt_01K6PZ3Q9E8W2V7XJ4N0B5C8RD', $sample->id);
        self::assertSame('2026-09-29T10:12:03+03:00', $sample->timestamp?->format(\DATE_ATOM));
        self::assertSame('transactional', $sample->data?->source);
        self::assertSame('hard', $sample->data->bounceType);
        self::assertSame('5.1.1', $sample->data->dsnCode);
        self::assertSame(['order_id' => '1001'], $sample->data->metadata);
        self::assertSame('recipient_suppressed', $sample->data->error);
        self::assertSame('smtp', $sample->data->route);
        self::assertSame('<abc123@magaza-ornek.com>', $sample->data->smtpMessageId);
    }

    #[Test]
    public function domains(): void
    {
        $this->mock->json(200, ['data' => [Fixtures::domain()]]);
        $this->mock->json(201, ['data' => Fixtures::domainWithRecords()]);
        $this->mock->json(200, ['data' => Fixtures::domainWithRecords(true)]);

        $client = $this->client();
        $list = $client->domains()->list();
        $created = $client->domains()->create('magaza-ornek.com');
        $verified = $client->domains()->verify(12);

        self::assertNull($list->meta());
        self::assertSame('magaza-ornek.com', $list->items()[0]->domain);
        self::assertFalse($list->items()[0]->verified);

        self::assertSame(12, $created->id);
        self::assertFalse($created->verified);
        self::assertNull($created->verifiedAt);
        self::assertSame('pending', $created->checks?->dkim);
        self::assertSame('fail', $created->checks->dmarc);
        self::assertSame('pending', $created->checks->returnPath);
        self::assertTrue($created->returnPathRequired);
        self::assertTrue($created->young?->isYoung);
        self::assertSame('2026-12-30', $created->young->until?->format('Y-m-d'));
        self::assertSame(500, $created->young->dailyCap);
        self::assertCount(3, $created->records);
        self::assertSame('DKIM', $created->records[0]->purpose);
        self::assertSame('update', $created->records[1]->action);
        self::assertSame('Mevcut kaydi degistirin.', $created->records[1]->note);
        self::assertNull($created->records[0]->note);
        self::assertTrue($created->records[2]->required);

        self::assertTrue($verified->verified);
        self::assertSame('verified', $verified->checks?->returnPath);
        self::assertNotNull($verified->verifiedAt);
    }

    #[Test]
    public function aDeletedDomainIsADeletion(): void
    {
        $this->mock->raw(204, '');

        $deletion = $this->client()->domains()->delete(12);

        self::assertTrue($deletion->deleted);
        self::assertSame(12, $deletion->id);
    }

    #[Test]
    public function theWebhookSecretIsRedactedInDumps(): void
    {
        $subscription = \SenderTR\Model\WebhookSubscription::fromArray(Fixtures::webhook(true));
        $secret = str_repeat('ab', 32);

        ob_start();
        var_dump($subscription);
        $dump = (string) ob_get_clean();

        self::assertStringNotContainsString($secret, $dump);
        self::assertStringNotContainsString($secret, print_r($subscription, true));
        self::assertStringNotContainsString($secret, (string) json_encode($subscription));
        self::assertStringContainsString('[redacted]', print_r($subscription, true));
    }

    #[Test]
    public function contactsAndUpsertOutcome(): void
    {
        $this->mock->json(201, ['data' => Fixtures::contact()]);
        $this->mock->json(200, ['data' => Fixtures::contact()]);
        $this->mock->json(200, ['data' => Fixtures::contact()]);
        $this->mock->json(200, ['created' => 1, 'updated' => 2, 'failed' => 1, 'errors' => [['index' => 3, 'email' => null, 'error' => 'invalid_email']]]);

        $client = $this->client();
        $new = $client->contacts()->upsert(['email' => 'ayse@example.com']);
        $existing = $client->contacts()->upsert(['email' => 'ayse@example.com']);
        $fetched = $client->contacts()->get(42);
        $bulk = $client->contacts()->bulkUpsert([['email' => 'a@example.com']]);

        self::assertTrue($new->created);
        self::assertFalse($existing->created);
        self::assertNull($fetched->created);
        self::assertSame(42, $fetched->id);
        self::assertSame('Yılmaz', $fetched->lastName);
        self::assertNull($fetched->phone);
        self::assertSame(['plan' => 'pro'], $fetched->customFields);
        self::assertSame(64, $fetched->engagementScore);
        self::assertSame('onay', $fetched->consentStatus);
        self::assertSame('2026-10-01T09:00:00+03:00', $fetched->consentAt?->format(\DATE_ATOM));
        self::assertSame('Bülten', $fetched->lists[0]->name);

        self::assertSame(2, $bulk->updated);
        self::assertSame(3, $bulk->errors[0]->index);
        self::assertNull($bulk->errors[0]->email);
        self::assertSame('invalid_email', $bulk->errors[0]->error);
    }

    #[Test]
    public function listsSegmentsCampaignsAndEcommerce(): void
    {
        $this->mock->json(200, ['data' => Fixtures::mailingList()]);
        $this->mock->json(200, ['data' => ['deleted' => true, 'id' => 3]]);
        $this->mock->json(200, ['data' => Fixtures::segment()]);
        $this->mock->json(200, ['data' => Fixtures::campaign()]);
        $this->mock->json(202, ['ok' => false, 'error' => 'contact_limit_reached', 'message' => 'Kişi limiti doldu']);
        $this->mock->json(200, [
            'ok' => true, 'contact_id' => 42, 'event' => 'order.completed', 'platform' => 'woocommerce', 'enrolled' => 2,
            'order' => ['id' => 'A-1001', 'total' => 249.9, 'currency' => 'TRY', 'counts_as_revenue' => true, 'attributed_campaign_id' => 12, 'attribution' => 'click'],
        ]);

        $client = $this->client();
        $list = $client->lists()->get(3);
        $deleted = $client->lists()->delete(3);
        $segment = $client->segments()->get(9);
        $campaign = $client->campaigns()->get(12);
        $limited = $client->ecommerce()->track(['event' => 'customer.created', 'email' => 'ayse@example.com']);
        $order = $client->ecommerce()->track(['event' => 'order.completed', 'email' => 'ayse@example.com']);

        self::assertTrue($list->isTacirList);
        self::assertSame(1250, $list->memberCount);
        self::assertNull($list->description);
        self::assertTrue($deleted->deleted);
        self::assertSame(3, $deleted->id);
        self::assertSame(830, $segment->estimatedCount);
        self::assertSame([['field' => 'engagement_score', 'operator' => '>', 'value' => 50]], $segment->rules);
        self::assertSame('completed', $campaign->status);
        self::assertSame('Tamamlandı', $campaign->statusLabel);
        self::assertSame(1248, $campaign->sentCount);
        self::assertNull($campaign->scheduledAt);
        self::assertSame(610, $campaign->stats?->uniqueOpens);
        self::assertSame(10, $campaign->stats->bouncesHard);
        self::assertSame(['track_opens' => true], $campaign->settings);
        self::assertFalse($limited->ok, 'A 202 with ok:false is returned, not thrown.');
        self::assertSame('contact_limit_reached', $limited->error);
        self::assertSame('woocommerce', $order->platform);
        self::assertSame(249.9, $order->order?->total);
        self::assertTrue($order->order->countsAsRevenue);
        self::assertSame(12, $order->order->attributedCampaignId);
        self::assertSame('click', $order->order->attribution);
    }

    #[Test]
    public function manualSuppressions(): void
    {
        $manual = ['reason' => 'manual', 'source' => 'api', 'source_label' => 'API', 'source_stream' => null, 'source_campaign_id' => null, 'note' => 'Hesap kapandı'] + Fixtures::suppression();
        $this->mock->json(201, ['data' => $manual], ['X-Request-Id' => 'req_s']);
        $this->mock->json(200, ['data' => Fixtures::suppression()]);
        $this->mock->json(200, ['data' => ['email' => 'ayse@example.com', 'removed' => true]]);

        $client = $this->client();
        $created = $client->suppressions()->create('ayse@example.com', 'Hesap kapandı');
        $existing = $client->suppressions()->create('ayse@example.com');
        $removed = $client->suppressions()->delete('ayse@example.com');

        self::assertTrue($created->created);
        self::assertSame('manual', $created->reason);
        self::assertSame('api', $created->source);
        self::assertSame('Hesap kapandı', $created->note);
        self::assertSame('req_s', $created->requestId);
        self::assertFalse($existing->created, 'An already suppressed address is returned with 200.');
        self::assertSame('hard_bounce', $existing->reason, 'A weightier existing suppression is not overwritten.');
        self::assertTrue($removed->removed);
        self::assertSame('ayse@example.com', $removed->email);
    }

    #[Test]
    public function sendWarningsAndCopiesThatCouldNotBeQueued(): void
    {
        $accepted = Fixtures::sendAccepted();
        $accepted['recipients'] = [
            ['email' => 'ayse@example.com', 'role' => 'to', 'id' => 'msg_1', 'message_id' => 'a@x', 'status' => 'queued'],
            ['email' => 'muhasebe@example.com', 'role' => 'cc', 'id' => null, 'message_id' => null, 'status' => 'failed', 'reason' => 'queue_unavailable'],
        ];
        $accepted['warnings'] = [['field' => 'from', 'message' => 'from_email kullanın']];
        $this->mock->json(202, $accepted);
        $this->mock->json(200, [
            'accepted' => 1, 'rejected' => 0,
            'results' => [['index' => 0, 'success' => true, 'id' => 'msg_2', 'warnings' => [['field' => 'variables', 'message' => 'W']]]],
            'warnings' => [['field' => 'defaults.tag', 'message' => 'tags kullanın']],
        ]);

        $client = $this->client();
        $response = $client->messages()->send(new SendRequest(to: 'ayse@example.com', subject: 'S', text: 'T'));
        $batch = $client->messages()->sendBatch([new SendRequest(to: 'a@example.com')]);

        self::assertSame('from', $response->warnings[0]->field);
        self::assertSame('from_email kullanın', $response->warnings[0]->message);
        self::assertNull($response->warnings[0]->index);
        self::assertCount(1, $response->failedRecipients());
        self::assertSame('muhasebe@example.com', $response->failedRecipients()[0]->email);
        self::assertSame('queue_unavailable', $response->failedRecipients()[0]->reason);
        self::assertFalse($response->recipients[0]->isFailed());
        self::assertSame('defaults.tag', $batch->warnings[0]->field);
        self::assertSame('variables', $batch->results[0]->warnings[0]->field);
    }

    #[Test]
    public function messageSearchAndItsWarnings(): void
    {
        $this->mock->json(200, Fixtures::page(Fixtures::message(), 1, 2) + ['warnings' => [['field' => 'from', 'message' => 'Son 30 gün']]]);
        $this->mock->json(200, Fixtures::page(Fixtures::message(), 2, 2));

        $page = $this->client()->messages()->list(to: 'ayse@example.com', tag: 'siparis', subject: 'Sipariş', perPage: 1);

        self::assertRequest($this->mock->last(), 'GET', '/messages?to=ayse%40example.com&tag=siparis&subject=Sipari%C5%9F&per_page=1');
        self::assertSame('from', $page->warnings()[0]->field);
        $next = $page->nextPage();
        self::assertNotNull($next);
        self::assertRequest($this->mock->last(), 'GET', '/messages?to=ayse%40example.com&tag=siparis&subject=Sipari%C5%9F&per_page=1&page=2');
        self::assertSame([], $next->warnings());
    }

    #[Test]
    public function statsAndAccountPlan(): void
    {
        $this->mock->json(200, ['data' => Fixtures::stats()]);
        $this->mock->json(200, ['data' => Fixtures::account()]);

        $client = $this->client();
        $stats = $client->messages()->stats();
        self::assertRequest($this->mock->last(), 'GET', '/stats');
        $account = $client->account()->me();

        self::assertSame(7, $stats->days);
        self::assertSame('2026-11-04', $stats->from?->format('Y-m-d'));
        self::assertSame('2026-11-10', $stats->to?->format('Y-m-d'));
        self::assertSame(197, $stats->transactional?->delivered);
        self::assertSame(98.5, $stats->transactional->rates?->delivery);
        self::assertSame(0.0, $stats->transactional->rates->complaint);
        self::assertNull($stats->transactional->rates->ctor);
        self::assertSame('free', $account->plan?->code);
        self::assertSame(1000, $account->limits?->transactionalDaily);
        self::assertNull($account->limits->transactionalMonthly);
        self::assertSame(2450, $account->usage?->transactionalThisMonth);
        self::assertTrue($account->can('messages:read'), '`send` grants it.');
        self::assertTrue($account->can('suppressions:read'));
        self::assertFalse($account->can('webhooks'));
        self::assertTrue(\SenderTR\Model\Account::fromArray(['abilities' => ['*']])->can('webhooks'));
        self::assertFalse(\SenderTR\Model\Account::fromArray(['abilities' => ['messages:read']])->can('send'));
    }

    #[Test]
    public function statsDaysAreLimited(): void
    {
        $this->expectException(\SenderTR\Exception\InvalidArgumentException::class);
        $this->client()->messages()->stats(91);
    }

    #[Test]
    public function webhookSubscriptionsAndSamples(): void
    {
        $this->mock->json(200, ['data' => Fixtures::webhook(), 'warnings' => [['field' => 'url', 'message' => 'Zaten var']]]);
        $this->mock->json(201, ['data' => Fixtures::webhook(true)]);
        $this->mock->json(200, ['data' => ['is_active' => false] + Fixtures::webhook(), 'warnings' => [['field' => 'events', 'message' => 'W']]]);
        $campaign = ['event' => 'opened', 'id' => 'evt_ornek_opened', 'timestamp' => Fixtures::AT, 'data' => [
            'source' => 'campaign', 'campaign_id' => 88, 'message_id' => 918273, 'email' => 'ayse@example.com', 'timestamp' => '2026-06-01 14:09:40',
        ]];
        $this->mock->json(200, [Fixtures::webhookEvent(), $campaign]);
        $this->mock->json(200, [Fixtures::webhookEvent(), $campaign]);

        $client = $this->client();
        $existing = $client->webhooks()->create('https://example.com/hook', ['delivered']);
        $created = $client->webhooks()->create('https://example.com/hook2', ['delivered']);
        $updated = $client->webhooks()->update(5, url: 'https://example.com/hook3', isActive: false);
        self::assertRequest($this->mock->last(), 'PATCH', '/webhooks/5', ['url' => 'https://example.com/hook3', 'is_active' => false]);
        $samples = $client->webhooks()->samples('opened');
        $first = $client->webhooks()->sample('opened');

        self::assertFalse($existing->created);
        self::assertNull($existing->secret);
        self::assertSame('url', $existing->warnings[0]->field);
        self::assertSame(2, $existing->failCount);
        self::assertSame(Fixtures::AT, $existing->lastTriggeredAt?->format(\DATE_ATOM));
        self::assertSame('api', $existing->createdVia);
        self::assertTrue($created->created);
        self::assertSame(64, \strlen((string) $created->secret));
        self::assertSame([], $created->warnings);
        self::assertFalse($updated->isActive);
        self::assertNull($updated->created);
        self::assertSame('events', $updated->warnings[0]->field);
        self::assertCount(2, $samples);
        self::assertSame('campaign', $samples[1]->data?->source);
        self::assertSame(88, $samples[1]->data->campaignId);
        self::assertSame('918273', $samples[1]->data->messageId);
        self::assertSame('transactional', $first->data?->source);
    }

    #[Test]
    public function updatingAWebhookNeedsAField(): void
    {
        $this->expectException(\SenderTR\Exception\InvalidArgumentException::class);
        $this->client()->webhooks()->update(5);
    }

    #[Test]
    public function domainVerifiedAndComplaintEvents(): void
    {
        $domain = \SenderTR\Webhook\WebhookEvent::fromArray([
            'event' => 'domain.verified', 'id' => 'evt_1', 'timestamp' => Fixtures::AT,
            'data' => ['domain_id' => 12, 'domain' => 'magaza-ornek.com', 'verified_at' => Fixtures::AT, 'timestamp' => Fixtures::AT],
        ]);
        $complaint = \SenderTR\Webhook\WebhookEventData::fromArray(['source' => 'transactional', 'reporter' => 'microsoft', 'type' => 'abuse', 'transactional_id' => 7]);

        self::assertSame(\SenderTR\Enum\WebhookEventType::DomainVerified, \SenderTR\Enum\WebhookEventType::from((string) $domain->event));
        self::assertNull($domain->data?->source);
        self::assertSame(12, $domain->data?->domainId);
        self::assertSame('magaza-ornek.com', $domain->data->domain);
        self::assertSame(Fixtures::AT, $domain->data->verifiedAt?->format(\DATE_ATOM));
        self::assertSame('microsoft', $complaint->reporter);
        self::assertSame('abuse', $complaint->type);
        self::assertSame('7', $complaint->transactionalId);
    }

    #[Test]
    public function campaignTemplateAndPreviewText(): void
    {
        $this->mock->json(200, ['data' => ['preview_text' => 'Seçili ürünlerde', 'template_id' => 4] + Fixtures::campaign()]);

        $campaign = $this->client()->campaigns()->update(12, ['template_id' => 4, 'list_ids' => []]);

        self::assertRequest($this->mock->last(), 'PUT', '/campaigns/12', ['template_id' => 4, 'list_ids' => []]);
        self::assertSame('Seçili ürünlerde', $campaign->previewText);
        self::assertSame(4, $campaign->templateId);
    }

    #[Test]
    public function aCampaignUpdateNeedsAKnownField(): void
    {
        $this->expectException(\SenderTR\Exception\InvalidArgumentException::class);
        $this->client()->campaigns()->update(12, ['status' => 'sent']);
    }

    #[Test]
    public function verificationCodesChargesAndBulkWarnings(): void
    {
        $item = ['smtp_message' => null, 'result' => 'invalid', 'kod' => 'sozdizimi', 'charged' => false, 'message' => 'emails[2] (3. adres): geçersiz'] + Fixtures::verification('gecersiz');
        $this->mock->json(200, [
            'results' => [Fixtures::verification(), ['charged' => false] + Fixtures::verification(), $item],
            'warnings' => [['index' => 1, 'field' => 'emails[1]', 'message' => 'Tekrarlı adres']],
        ]);
        $this->mock->json(200, ['result' => 'kep', 'kod' => 'kep', 'warnings' => [['field' => 'email', 'message' => 'W']]] + Fixtures::verification());

        $client = $this->client();
        $results = $client->verifyBulk(['ayse@example.com', 'AYSE@example.com', 'gecersiz']);
        $kep = $client->verify('ayse@example.com');

        self::assertTrue($results[0]->charged);
        self::assertSame([], $results[0]->warnings);
        self::assertFalse($results[1]->charged);
        self::assertSame(1, $results[1]->warnings[0]->index);
        self::assertSame('sozdizimi', $results[2]->code);
        self::assertNull($results[2]->smtpMessage);
        self::assertSame('emails[2] (3. adres): geçersiz', $results[2]->message);
        self::assertSame(\SenderTR\Enum\VerificationStatus::Kep->value, $kep->result);
        self::assertSame('kep', $kep->code);
        self::assertSame('email', $kep->warnings[0]->field);
    }

    #[Test]
    public function forgetRemainingSuppressionTemplateAndContactWarnings(): void
    {
        $this->mock->json(200, [
            'success' => true, 'email' => 'a***@example.com', 'deleted' => ['delivery_logs' => 3], 'skipped_in_progress' => 0, 'anonymized' => 2,
            'review_pending' => 1, 'not_processed_for_restricted_key' => ['verification_results'], 'suppressed' => true, 'retained' => [], 'message' => 'OK',
        ]);
        $this->mock->json(200, ['data' => ['email' => 'ayse@example.com', 'removed' => true, 'remaining_suppression' => Fixtures::suppression()]]);
        $this->mock->json(200, ['data' => ['unchanged' => true] + Fixtures::template()]);
        $warnings = [['field' => 'consent_status', 'message' => 'Ret bildirmiş']];
        $this->mock->json(200, ['data' => Fixtures::contact(), 'warnings' => $warnings]);
        $this->mock->json(200, ['data' => Fixtures::contact(), 'warnings' => $warnings]);
        $this->mock->json(200, ['created' => 1, 'updated' => 0, 'failed' => 0, 'errors' => [], 'warnings' => [['index' => 0] + $warnings[0]]]);

        $client = $this->client();
        $forgotten = $client->recipients()->forget('ayse@example.com');
        $removed = $client->suppressions()->delete('ayse@example.com');
        $template = $client->templates()->newVersion('siparis-alindi', ['from_name' => null]);
        self::assertRequest($this->mock->last(), 'PUT', '/templates/siparis-alindi', ['from_name' => null]);
        $upserted = $client->contacts()->upsert(['email' => 'ayse@example.com']);
        $updated = $client->contacts()->update(42, ['status' => 'active']);
        $bulk = $client->contacts()->bulkUpsert([['email' => 'ayse@example.com']]);

        self::assertSame(2, $forgotten->anonymized);
        self::assertSame(1, $forgotten->reviewPending);
        self::assertSame(['verification_results'], $forgotten->notProcessedForRestrictedKey);
        self::assertSame('hard_bounce', $removed->remainingSuppression?->reason);
        self::assertTrue($template->unchanged);
        self::assertSame('consent_status', $upserted->warnings[0]->field);
        self::assertSame('consent_status', $updated->warnings[0]->field);
        self::assertSame(0, $bulk->warnings[0]->index);
    }
}
