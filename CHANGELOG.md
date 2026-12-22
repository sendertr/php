# Değişiklik günlüğü

Bu projedeki tüm önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/) esas alınarak hazırlanmıştır ve proje [Anlamsal Sürümleme](https://semver.org/lang/tr/) kurallarına uyar. SenderTR API'si beta aşamasında olduğu için sürümler `0.x` olarak kalır: `0.1.x` içinde yalnızca geriye uyumlu eklemeler yapılır, kırıcı değişiklikler `0.2.0` ve bir UPGRADE notuyla gelir. PHP alt sınırının yükseltilmesi bir ara sürümde (minor) bu dosyada belirtilerek yapılabilir.

## [Yayımlanmamış]

## [0.3.0] - 2026-12-22

OpenAPI belirtimi 1.11.0'a (`resources/openapi/1.11.0.json`) güncellendi. Var olan yöntemler ve yapıcı parametreleri korunur; yeni parametreler yalnızca sona eklendi. Bağımlılık kısıtı `^0.2` olan projeler `^0.3`'e yükseltmelidir.

### Eklenenler

- `messages()->stats(?days)` (`GET /stats`): `Model\Stats`, `TransactionalStats`, `StatsRates`.
- `messages()->list()` için `to`, `tag`, `subject` süzgeçleri (son 30 gün) ve `Page::warnings()`.
- `webhooks()->get(id)`, `update(id, ?url, ?events, ?isActive)` (`PATCH`), `samples(?event)`; `WebhookSubscription` üzerinde `failCount`, `lastTriggeredAt`, `createdVia`, `warnings`, `created`.
- `campaigns()->update(id, array)` (`PUT`), `campaigns()->delete(id)`; `Campaign` ve `CampaignRequest` üzerinde `previewText`, `templateId`. Belirtimdeki 54 işlemin tamamı (takma adlar ve `POST /webhooks/ecommerce/{token}` hariç) kapsanır.
- Uyarılar: `Response\Warning`; gönderim, toplu gönderim, doğrulama, webhook ve kişi yanıtlarında `warnings`.
- `SendRecipient::isFailed()`, `SendResponse::failedRecipients()` (`failed` / `queue_unavailable` kopyalar).
- `Account::$plan`, `$limits`, `$usage`.
- `VerificationResult::$code` (`kod`), `$charged`, `$message`, `$warnings`; `VerificationStatus::Kep`.
- `WebhookEventType::DomainVerified` (`domain.verified`); `WebhookEventData` üzerinde `domainId`, `domain`, `verifiedAt`, `reporter`, `type`, `transactionalId`.
- `RecipientForgetResult::$anonymized`, `$reviewPending`, `$notProcessedForRestrictedKey`; `SuppressionRemoval::$remainingSuppression`; `Template::$unchanged`; `Contact::$warnings`, `ContactBulkResult::$warnings`.
- `FakeHttpClientFactory` yeni uçlar ve alanlar için varsayılan yanıt verir.

### Değişenler

- `variables` artık string dışında sayı, boolean ve `null` değer de kabul eder (`SendRequest`, `SendRequestBuilder`). `SendRequest::$variables` türü buna göre genişledi: bu alanı okuyan kodda statik analiz uyarısı görülebilir. `X-SenderTR-Variables` başlığı string değerli kalır.
- `Account::can()`: `send` yetkisi `messages:read` ve `suppressions:read` yerine de geçer, `*` her yetkiyi verir.
- `WebhookEventType` ve `VerificationStatus` enum'larına yeni durum eklendi; bu enum'lar üzerinde `default` kolu olmayan `match` ifadelerini güncelleyin.
- `Client::VERSION` 0.3.0, `Client::API_SPEC_VERSION` 1.11.0; belirtim anlık görüntüsü 1.5.0'dan 1.11.0'a taşındı.

### API davranışında dikkat edilecekler

- Kuyruğa alınamayan ileti `503 queue_unavailable` (toplu gönderimde ileti bazında ret, cc/bcc/ekte kopya bazında `failed`) ile bildirilir.
- Ayrılmış alan adlarındaki (`example.com` gibi) alıcılar `422 recipient_domain_reserved` alır.
- `webhooks()->create()`, aynı adres ve olaylarla etkin kayıt varsa onu `secret` olmadan döner (`created: false`). Webhook adresi `https://` olmalıdır.
- Kampanya taslağında konu en çok 255, gönderen adı en çok 100 karakterdir; hedef tek liste ya da tek segmenttir; `message_type` `system` kabul edilmez.
- `verifyBulk()` 45 saniyeye kadar sürebilir; varsayılan 30 saniyelik profil zaman aşımını yükseltin.

## [0.2.0] - 2026-12-14

OpenAPI belirtimi 1.5.0'a (`resources/openapi/1.5.0.json`) güncellendi; geriye uyumlu, yalnızca eklemeler.

### Eklenenler

- Alan adları kaynağı (`domains()`, yetki `domains`): `list`, `create`, `get`, `verify`, `delete`; belirtimdeki 49 işlemin tamamı (takma adlar ve `POST /webhooks/ecommerce/{token}` hariç) kapsanır.
- Yanıt nesneleri `Model\Domain`, `DomainWithRecords`, `DomainRecord`, `DomainChecks`, `DomainYoung`.
- Webhook olay verisinde (`WebhookEventData`) SMTP relay ön reddi için `error`, `route`, `smtpMessageId` alanları (belirtim 1.4.1).
- `429 recipient_rate_limited` hatasında `limit` ve `window_minutes`, istisnanın `details` alanından okunur (belirtim 1.4.2); alan adı hata kodları (`domain_in_use` için `active_campaigns`, `smtp_credentials` dahil) belgelendi.
- `FakeHttpClientFactory` alan adı uçları için varsayılan yanıtlar verir.

### Değişenler

- `Client::VERSION` 0.2.0, `Client::API_SPEC_VERSION` 1.5.0; belirtim anlık görüntüsü 1.4.0'dan 1.5.0'a taşındı.

## [0.1.0] - 2026-11-12

İlk sürüm. SenderTR OpenAPI belirtimi 3.2.1, API sürümü 1.4.0'ı (`resources/openapi/1.4.0.json`) kapsar.

### Eklenenler

- Belirtimdeki 44 işlem için HTTP istemcisi (takma ad uçları ve `POST /webhooks/ecommerce/{token}` hariç):
  - `messages()`: `send`, `sendBatch`, `sendToEach`, `sendToRecipients`, `list`, `get`, `cancel`
  - `recipients()->forget()`, `checkContent()`, `verify()`, `verifyBulk()`, `account()->me()`
  - `suppressions()`: `list`, `create`, `get`, `delete`, `removalRequests`, `requestRemoval`, `removalRequest`
  - `templates()`: `list`, `create`, `get`, `newVersion`, `delete`, `activate`
  - `webhooks()`: `list`, `create`, `sample`, `delete`; `ecommerce()->track()`
  - `contacts()`: `list`, `get`, `upsert`, `bulkUpsert`, `update`, `delete`
  - `lists()`: `list`, `get`, `create`, `update`, `delete`; `segments()`: `list`, `get`; `campaigns()`: `list`, `get`, `createDraft`
- Her yanıt şeması için salt okunur, tipli yanıt nesneleri (`SendResponse`, `BatchResponse`, `Message`, `Template`, `Contact`, `Campaign`, `Account`, `VerificationResult`, `ContentCheckResult`, `WebhookSubscription`, `WebhookEvent` …); her birinde `requestId` ve ham `raw` yükü.
- İstek gövdesi nesneleri: `Model\TemplateRequest`, `ContactRequest`, `CampaignRequest`, `ContentCheckRequest`, `EcommerceEvent`; dizi gövdelerde belirtimde olmayan alan reddedilir.
- Liste işlemlerinde belirtimdeki filtreler, `per_page` sınırları ve `page` başlangıç sayfası; sayfalar arasında tembel gezinen `Page<T>`.
- Webhook imzası doğrulama: `Webhook\WebhookSignature` (`X-SenderTR-Signature`, HMAC-SHA256, 5 dakikalık tolerans), `WebhookSignatureException`; `Profile::$webhookSecret` artık kullanılıyor.
- Profil modeli: `Profile`, `Profile::fromArray()` (snake_case anahtarlar), `ProfileDefaults`, `RetryConfig`.
- Profil çözücüler: `ProfileResolver` arayüzü, `StaticProfileResolver`, `EnvProfileResolver` (`SENDERTR_API_KEY`, `SENDERTR_<AD>_API_KEY`), `ChainProfileResolver`.
- `ClientRegistry`: tembel ve ada göre önbellekli `get()`, `default()`, hiç önbelleğe alınmayan `using()`, `has()`, çözümleme sırasını uygulayan `select()`.
- `Http\HttpClientFactory` arayüzü ve profilin zaman aşımını uygulayan varsayılan `GuzzleHttpClientFactory`; PSR-18/PSR-17 enjeksiyonu; isteğe bağlı PSR-3 günlükleyici.
- `Message\SendRequest` değişmez DTO'su, `SendRequestBuilder`, `withProfileDefaults()`; `Attachment` (yol, akış ya da ham içerikten base64).
- Enum'lar: `MessageStatus`, `MessageEventType`, `Priority`, `ConsentStatus`, `ConsentSource`, `ContactStatus`, `CampaignStatus`, `MessageType`, `SuppressionReason`, `SuppressionSource`, `RemovalRequestStatus`, `VerificationStatus`, `WebhookEventType`, `EcommerceEventType`.
- `Mail\HeaderOptions`: dokuz `X-SenderTR-*` başlığının ayrıştırılması ve silinecek başlık listesi.
- Çoklu alıcı kuralı: `Messages::sendToRecipients()`, `SendOutcome`, `MultipleRecipientsNotSupportedException`. Toplu gönderimde cc, bcc ve ek istek göndermeden reddedilir.
- Yeniden deneme (varsayılan kapalı) ve `Idempotency-Key` yönetimi: 429'da `retry_after` ya da `Retry-After` başlığı, 409 `idempotency_in_progress` aynı anahtarla, 5xx/ağ hatalarında yalnızca GET ve `/send`, `/send/batch`; `sendToEach` için parça başına türetilmiş anahtar; `Idempotent-Replayed` başlığı `replayed` alanında.
- İstisna hiyerarşisi: `SenderTRException` (`errorCode`, `httpStatus`, `requestId`, koda özgü alanlar için `details`) ve alt sınıfları, `IdempotencyInProgressException` dahil.
- Test yardımcıları: `Testing\FakeHttpClientFactory` (44 işlem için şemaya uygun varsayılan yanıtlar, profil başına geçmiş, kuyruklu yanıtlar, `assertSent`, `assertSentWithProfile`, `assertNothingSent`, `assertSentCount`), `Testing\FakeSleeper`.
- API anahtarı ve webhook imza anahtarı koruması: `#[\SensitiveParameter]`, `__debugInfo()` maskelemesi, argümansız yığın izleri, istek başlığı taşımayan istisnalar.
- Belirtim anlık görüntüsüne karşı uyum testi (`SpecConformanceTest`): işlem kapsamı, yanıt alanları, enum değerleri, istek alanları.
- Podman araç zinciri (`Containerfile`, `Makefile`), PHPUnit paketi, PHPStan seviye 9, PER-CS 2.0, GitHub Actions iş akışları ve Dependabot yapılandırması.

[Yayımlanmamış]: https://git.alastyr.dev/sendertr/php/compare/0.3.0...HEAD
[0.3.0]: https://git.alastyr.dev/sendertr/php/compare/0.2.0...0.3.0
[0.2.0]: https://git.alastyr.dev/sendertr/php/compare/0.1.0...0.2.0
[0.1.0]: https://git.alastyr.dev/sendertr/php/releases/tag/0.1.0
