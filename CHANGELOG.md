# Değişiklik günlüğü

Bu projedeki tüm önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/) esas alınarak hazırlanmıştır ve proje [Anlamsal Sürümleme](https://semver.org/lang/tr/) kurallarına uyar. SenderTR API'si beta aşamasında olduğu için sürümler `0.x` olarak kalır: `0.1.x` içinde yalnızca geriye uyumlu eklemeler yapılır, kırıcı değişiklikler `0.2.0` ve bir UPGRADE notuyla gelir. PHP alt sınırının yükseltilmesi bir ara sürümde (minor) bu dosyada belirtilerek yapılabilir.

## [Yayımlanmamış]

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

[Yayımlanmamış]: https://git.alastyr.dev/sendertr/php/compare/0.1.0...HEAD
[0.1.0]: https://git.alastyr.dev/sendertr/php/releases/tag/0.1.0
