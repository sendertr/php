# Değişiklik günlüğü

Bu projedeki tüm önemli değişiklikler bu dosyada belgelenir.

Biçim [Keep a Changelog](https://keepachangelog.com/tr-TR/1.1.0/) esas alınarak hazırlanmıştır ve proje [Anlamsal Sürümleme](https://semver.org/lang/tr/) kurallarına uyar. SenderTR API'si beta aşamasında olduğu için sürümler `0.x` olarak kalır: `0.1.x` içinde yalnızca geriye uyumlu eklemeler yapılır, kırıcı değişiklikler `0.2.0` ve bir UPGRADE notuyla gelir. PHP alt sınırının yükseltilmesi bir ara sürümde (minor) bu dosyada belirtilerek yapılabilir.

## [Yayımlanmamış]

## [0.1.0] - 2026-11-10

İlk sürüm. SenderTR OpenAPI belirtimi v1.1.0'ı (`resources/openapi/1.1.0.json`) kapsar.

### Eklenenler

- Belirtimdeki 25 işlemin tamamı için HTTP istemcisi: `messages()` (`send`, `sendBatch`, `sendToEach`, `list`, `get`, `cancel`), `templates()` (`list`, `create`, `get`, `newVersion`, `delete`, `activate`), `verify()`, `checkContent()`, `account()->me()`, `webhooks()` (`list`, `create`), `contacts()` (`list`, `upsert`, `update`, `delete`), `lists()` (`list`, `create`), `segments()->list()`, `campaigns()` (`list`, `createDraft`).
- Profil modeli: `Profile`, `Profile::fromArray()` (snake_case anahtarlar), `ProfileDefaults`, `RetryConfig`.
- Profil çözücüler: `ProfileResolver` arayüzü, `StaticProfileResolver`, `EnvProfileResolver` (`SENDERTR_API_KEY`, `SENDERTR_<AD>_API_KEY`), `ChainProfileResolver`.
- `ClientRegistry`: tembel ve ada göre önbellekli `get()`, `default()`, hiç önbelleğe alınmayan `using()`, `has()`, çözümleme sırasını uygulayan `select()`.
- `Http\HttpClientFactory` arayüzü ve profilin zaman aşımını uygulayan varsayılan `GuzzleHttpClientFactory`; PSR-18/PSR-17 enjeksiyonu; isteğe bağlı PSR-3 günlükleyici.
- `Message\SendRequest` değişmez DTO'su, `SendRequestBuilder`, `withProfileDefaults()`; `Attachment` (yol, akış ya da ham içerikten base64).
- Tipli yanıtlar: `SendResponse`, `Message`, `MessageEvent`; genel `Result` ve sayfalar arasında tembel gezinen `Page<T>`.
- Enum'lar: `MessageStatus`, `MessageEventType`, `Priority`, `ConsentStatus`; istek DTO'ları `Model\Template`, `Model\Contact`.
- `Mail\HeaderOptions`: dokuz `X-SenderTR-*` başlığının ayrıştırılması ve silinecek başlık listesi.
- Çoklu alıcı kuralı: `Messages::sendToRecipients()`, `SendOutcome`, `MultipleRecipientsNotSupportedException`.
- Yeniden deneme (varsayılan kapalı) ve `Idempotency-Key` yönetimi: 429'da `retry_after`, 5xx/ağ hatalarında yalnızca GET ve `/send`, `/send/batch`; `sendToEach` için parça başına türetilmiş anahtar.
- İstisna hiyerarşisi: `SenderTRException` (`errorCode`, `httpStatus`, `requestId`) ve alt sınıfları.
- Test yardımcıları: `Testing\FakeHttpClientFactory` (profil başına geçmiş, kuyruklu/varsayılan yanıtlar, `assertSent`, `assertSentWithProfile`, `assertNothingSent`, `assertSentCount`), `Testing\FakeSleeper`.
- API anahtarı koruması: `#[\SensitiveParameter]`, `__debugInfo()` maskelemesi, argümansız yığın izleri, istek başlığı taşımayan istisnalar.
- Podman araç zinciri (`Containerfile`, `Makefile`), PHPUnit paketi, PHPStan seviye 9, PER-CS 2.0, GitHub Actions iş akışları ve Dependabot yapılandırması.

[Yayımlanmamış]: https://git.alastyr.dev/sendertr/php/compare/0.1.0...HEAD
[0.1.0]: https://git.alastyr.dev/sendertr/php/releases/tag/0.1.0
