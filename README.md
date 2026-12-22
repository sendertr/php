# sendertr/php

SenderTR işlemsel ve pazarlama e-posta API'si için çerçeveden bağımsız PHP SDK'sı.

- PHP 8.3, 8.4 ve 8.5
- Varsayılan HTTP istemcisi Guzzle; istenirse herhangi bir PSR-18 istemcisi (PSR-17 fabrikalarıyla) kullanılabilir
- İsteğe bağlı PSR-3 günlükleyici
- [OpenAPI belirtimindeki](https://docs.sendertr.com/openapi.json) (OpenAPI 3.2.1, API sürümü 1.11.0) 54 işlem, tipli yanıt nesneleriyle; SMTP yok
- Webhook imzası doğrulama (`X-SenderTR-Signature`)
- Symfony, Laravel ya da WordPress bağımlılığı yok

Bu paketin üzerine entegrasyon yazanların dayanacağı genel sözleşme [aşağıda](#genel-sözleşme-bu-paketin-üzerine-entegrasyon-yazanlar-için) ayrıntılı olarak anlatılıyor.

> Paket `0.x` sürümündedir. Bir alt sürüm içinde (ör. `0.3.x`) yalnızca geriye uyumlu eklemeler yapılır; kırıcı değişiklikler yeni bir alt sürüm (ör. `0.4.0`) ve bir UPGRADE notuyla gelir.

## İçindekiler

- [Kurulum](#kurulum)
- [Hızlı başlangıç](#hızlı-başlangıç)
- [Profiller: dört kullanım seviyesi](#profiller-dört-kullanım-seviyesi)
- [Kaynaklar (tüm işlemler)](#kaynaklar-tüm-işlemler)
- [Webhook imzası doğrulama](#webhook-imzası-doğrulama)
- [Hata yönetimi](#hata-yönetimi)
- [Yeniden deneme ve idempotency](#yeniden-deneme-ve-idempotency)
- [Genel sözleşme (bu paketin üzerine entegrasyon yazanlar için)](#genel-sözleşme-bu-paketin-üzerine-entegrasyon-yazanlar-için)
- [FakeHttpClientFactory ile test](#fakehttpclientfactory-ile-test)
- [API anahtarı güvenliği](#api-anahtarı-güvenliği)
- [Geliştirme](#geliştirme)

## Kurulum

```bash
composer require sendertr/php
```

Ek bir yapılandırma gerekmez; Guzzle paketle birlikte gelir.

## Hızlı başlangıç

Ortamda yalnızca `SENDERTR_API_KEY` tanımlıysa (panelden üretilen `str_…` anahtarı ya da bir gönderim hesabının API anahtarı):

```php
require __DIR__ . '/vendor/autoload.php';

use SenderTR\ClientRegistry;
use SenderTR\EnvProfileResolver;
use SenderTR\Message\SendRequest;

$sendertr = (new ClientRegistry(new EnvProfileResolver()))->default();

$response = $sendertr->messages()->send(new SendRequest(
    to: 'alici@example.com',
    subject: 'Siparişiniz alındı',
    html: '<p>Merhaba Ayşe, siparişiniz yola çıktı.</p>',
    fromEmail: 'bildirim@firmaniz.com.tr',
));

echo $response->id;     // msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD
echo $response->status; // queued
```

> `alici@example.com` yerine kendi adresinizi yazın; ayrılmış alan adları `422 recipient_domain_reserved` döner. `firmaniz.com.tr` yerine de doğruladığınız alan adını kullanın.

## Profiller: dört kullanım seviyesi

Bir **profil**, tek bir SenderTR API anahtarı ve onun ayarlarıdır (`SenderTR\Profile`). Paket profil adlarına özel bir anlam yüklemez.

> **Ad önerisi:** Profillerinize, kullanıcıların SenderTR panelinde gördüğü gönderim hesabı adlarını verin (ör. panelde "transactional" ve "pazarlama" adlı iki gönderim hesabı varsa profiller de `transactional` ve `pazarlama` olsun). Böylece aynı ad paneldeki ve uygulamanızdaki aynı hesabı gösterir.

### Profil ayarları

`Profile::fromArray(string $name, array $config)` tüm çerçeve yapılandırmalarının yeniden kullandığı **snake_case** anahtarları okur:

| Anahtar | Tür | Varsayılan | Açıklama |
|---|---|---|---|
| `api_key` | string | — (zorunlu) | `X-Api-Key` başlığında gönderilir |
| `base_url` | string | `https://api.sendertr.com/v1` | API kök adresi |
| `timeout` | int/float | `30` | Saniye cinsinden istek zaman aşımı |
| `retry.max_attempts` | int | `1` | Mantıksal çağrı başına toplam deneme sayısı (1 = yeniden deneme yok) |
| `defaults.from_email`, `defaults.from_name`, `defaults.reply_to` | string | — | Gönderimde boş bırakılan alanları doldurur |
| `defaults.tags` | list&lt;string&gt; | — | |
| `defaults.metadata` | nesne | — | |
| `defaults.track_opens`, `defaults.track_clicks` | bool | — | |
| `defaults.priority` | `normal` \| `critical` | — | |
| `split_recipients` | bool | `false` | Birden çok alıcılı iletiler alıcı başına ayrı gönderilsin mi ([kural](#çoklu-alıcı-kuralı)) |
| `webhook_secret` | string | `null` | Webhook imza anahtarı; `WebhookSignature::fromProfile()` kullanır |

Bilinmeyen üst düzey anahtarlar yok sayılır (çerçeveler kendi ayarlarını yanına koyabilsin diye); `defaults` altındaki bilinmeyen anahtarlar ise yazım hatası olarak `InvalidArgumentException` fırlatır.

```php
use SenderTR\Profile;

$profile = Profile::fromArray('transactional', [
    'api_key' => $_ENV['SENDERTR_TRANSACTIONAL_API_KEY'],
    'timeout' => 10,
    'retry' => ['max_attempts' => 3],
    'defaults' => [
        'from_email' => 'bildirim@firmaniz.com.tr',
        'from_name' => 'Mağaza',
        'track_clicks' => false,
    ],
    'split_recipients' => true,
]);
```

### Seviye 1: Tek anahtar

Yalnızca bir ortam değişkeni yeter: `SENDERTR_API_KEY` örtük `default` profilini oluşturur.

```php
$client = (new ClientRegistry(new EnvProfileResolver()))->default();
```

### Seviye 2: Statik çoklu profil

Adlandırılmış profiller ve bir varsayılan. Ortam değişkeni kuralı `SENDERTR_<AD>_API_KEY`'dir: profil adı büyük harfe çevrilir, harf/rakam dışındaki karakter dizileri `_` olur (`transactional-tr` → `SENDERTR_TRANSACTIONAL_TR_API_KEY`). `default` profili için `SENDERTR_API_KEY` (ya da `SENDERTR_DEFAULT_API_KEY`) okunur.

```bash
SENDERTR_API_KEY=str_...
SENDERTR_PAZARLAMA_API_KEY=str_...
```

```php
use SenderTR\ChainProfileResolver;
use SenderTR\StaticProfileResolver;

// Yalnızca ortamdan; ortak ayarlar ikinci parametreyle:
$registry = new ClientRegistry(new EnvProfileResolver(config: ['timeout' => 10]), defaultProfile: 'default');

// Ya da yapılandırma dizisinden (Laravel/Symfony yapılandırmaları böyle görünür):
$registry = new ClientRegistry(
    StaticProfileResolver::fromConfig([
        'transactional' => ['api_key' => getenv('SENDERTR_TRANSACTIONAL_API_KEY')],
        'pazarlama' => ['api_key' => getenv('SENDERTR_PAZARLAMA_API_KEY'), 'split_recipients' => true],
    ]),
    defaultProfile: 'transactional',
);

$registry->get();            // transactional (yapılandırılan varsayılan)
$registry->get('pazarlama'); // adıyla
$registry->has('destek');    // false

// Önce statik yapılandırma, bulunamazsa ortam:
$resolver = new ChainProfileResolver($staticResolver, new EnvProfileResolver());
```

### Seviye 3: Dinamik / çok kiracılı

Anahtarlar veritabanında, Vault'ta vb. ise kendi `ProfileResolver`'ınızı yazın ya da hazır bir `Profile` ile `using()` çağırın.

```php
use SenderTR\Exception\ProfileNotFoundException;
use SenderTR\Profile;
use SenderTR\ProfileResolver;

final class TenantProfileResolver implements ProfileResolver
{
    public function __construct(private TenantRepository $tenants) {}

    public function resolve(string $name): Profile
    {
        $tenant = $this->tenants->find($name) ?? throw new ProfileNotFoundException($name);

        return Profile::fromArray($name, ['api_key' => $tenant->sendertrKey]);
    }
}

$registry = new ClientRegistry(new TenantProfileResolver($tenants));
$registry->get('kiraci-42')->messages()->send($request);

// Önbelleğe alınmayan, tek seferlik istemci:
$client = $registry->using(new Profile('kiraci-42', $tenant->sendertrKey));
```

`using()` ile oluşturulan istemciler **hiçbir zaman önbelleğe alınmaz**; uzun yaşayan süreçlerde (kuyruk işçileri, Octane, RoadRunner) bir kiracının anahtarı başka bir isteğe sızmaz.

### Seviye 4: İleti başına seçim

Tüketiciler profili ileti başına seçer; çekirdek bunun için `get(name)`, `select()` ve [`HeaderOptions`](#sendertrmailheaderoptions) sağlar.

```php
use SenderTR\Mail\HeaderOptions;

$options = HeaderOptions::fromHeaders($email->getHeaders());
$client = $registry->select(explicitProfile: $profileFromCall, messageProfile: $options->profile);
```

### Kurallar

- **Çözümleme sırası:** çağrıda açıkça verilen profil → ileti başına seçici (ör. `X-SenderTR-Profile` başlığı) → yapılandırılan varsayılan → `default`. `ClientRegistry::select()` bu sırayı uygular.
- **Bilinmeyen ad** `ProfileNotFoundException` fırlatır; hiçbir zaman sessizce başka bir profile düşülmez.
- `get()` istemcileri ilk kullanımda oluşturur ve ada göre önbelleğe alır (aynı ad → aynı nesne).
- `using()` her çağrıda yeni bir istemci döndürür.
- `Client` değişmezdir, tek bir profile bağlıdır ve küresel durum tutmaz.

## Kaynaklar (tüm işlemler)

Her `Client` aşağıdaki kaynakları sunar. Tüm yanıtlar belirtimdeki şemalara karşılık gelen salt okunur (`readonly`) nesnelerdir; liste işlemleri `SenderTR\Response\Page<T>` döndürür. İstek gövdeleri için hem tipli nesne (`SenderTR\Model\…Request`) hem de API biçiminde dizi kabul edilir; dizide belirtimde olmayan bir alan `InvalidArgumentException` fırlatır (yazım hatalarını yakalamak için).

**Gönderim ve iletiler** (yetki `send`; iletileri, özeti ve engel listesini okumak için `messages:read` / `suppressions:read` de yeter, `send` bunları kapsar)

| Yöntem | HTTP | Dönüş |
|---|---|---|
| `messages()->send(SendRequest, ?idempotencyKey)` | `POST /send` | `SendResponse` |
| `messages()->sendBatch(list<SendRequest>, ?SendRequest $defaults, ?idempotencyKey)` | `POST /send/batch` (en çok 500) | `BatchResponse` |
| `messages()->sendToEach(SendRequest $base, list<string> $recipients, ?idempotencyKey)` | `POST /send/batch`, 500'lük parçalar | `list<BatchResponse>` |
| `messages()->sendToRecipients(SendRequest $base, list<string> $recipients, ?idempotencyKey)` | çoklu alıcı kuralı | `SendOutcome` |
| `messages()->list(status, from, toDate, perPage ≤ 100, page, to, tag, subject)` | `GET /messages` | `Page<Message>` |
| `messages()->stats(?days ≤ 90)` | `GET /stats` (işlemsel sayılar ve oranlar) | `Stats` |
| `messages()->get(id)` | `GET /messages/{id}` | `Message` (olaylarıyla) |
| `messages()->cancel(id)` | `DELETE /messages/{id}` | `MessageCancellation` |
| `recipients()->forget(email)` | `POST /recipients/forget` | `RecipientForgetResult` |
| `checkContent(ContentCheckRequest\|array)` | `POST /check/content` (kredi düşmez) | `ContentCheckResult` |
| `suppressions()->list(email, reason, since, perPage ≤ 500, page)` | `GET /suppressions` | `Page<Suppression>` |
| `suppressions()->create(email, ?note)` | `POST /suppressions`: elle engel (`manual`, kaynak `api`); her gönderimi durdurur | `Suppression` (`created`: yeni engel mi, zaten engelli mi) |
| `suppressions()->get(email)` | `GET /suppressions/{email}` (listede değilse 404) | `Suppression` |
| `suppressions()->delete(email)` | `DELETE /suppressions/{email}`: yalnızca sizin eklediğiniz elle engel; diğerleri 422 `not_removable` | `SuppressionRemoval` |
| `suppressions()->removalRequests(status, perPage ≤ 200, page)` | `GET /suppressions/removal-requests` | `Page<RemovalRequest>` |
| `suppressions()->requestRemoval(email, note)` | `POST /suppressions/removal-requests` (`note` zorunlu, en az 10 karakter) | `RemovalRequest` |
| `suppressions()->removalRequest(id)` | `GET /suppressions/removal-requests/{id}` | `RemovalRequest` |

**Şablonlar** (yetki `templates`; şablonla gönderim için `send` yeter)

| Yöntem | HTTP | Dönüş |
|---|---|---|
| `templates()->list()` | `GET /templates` (sayfalanmaz, en çok 200) | `Page<TemplateSummary>` |
| `templates()->create(TemplateRequest\|array)` | `POST /templates` | `Template` |
| `templates()->get(key)` | `GET /templates/{key}` | `Template` |
| `templates()->newVersion(key, TemplateRequest\|array)` | `PUT /templates/{key}` (verilmeyen alan korunur, `null`/`""` temizler) | `Template` (`unchanged`: içerik aynıysa yeni sürüm açılmaz) |
| `templates()->delete(key)` | `DELETE /templates/{key}` | `Deletion` |
| `templates()->activate(key, version)` | `POST /templates/{key}/activate/{version}` | `Template` |

**Doğrulama ve hesap**

| Yöntem | HTTP | Dönüş |
|---|---|---|
| `verify(email)` | `POST /verify` (yetki `verify`, 1 kredi) | `VerificationResult` |
| `verifyBulk(list<string>)` | `POST /verify/bulk` (en çok 100, tekil adres başına 1 kredi) | `list<VerificationResult>` |
| `account()->me()` | `GET /me` (yetki gerekmez; bağlantı testi) | `Account` |

**Webhook'lar** (yetki `webhooks`; e-ticaret `contacts:write`)

| Yöntem | HTTP | Dönüş |
|---|---|---|
| `webhooks()->list()` | `GET /webhooks` | `Page<WebhookSubscription>` |
| `webhooks()->create(url, list<WebhookEventType\|string>)` | `POST /webhooks` | `WebhookSubscription` (`secret` yalnızca yeni kayıtta bir kez döner; `created`) |
| `webhooks()->get(id)` | `GET /webhooks/{id}` | `WebhookSubscription` |
| `webhooks()->update(id, ?url, ?events, ?isActive)` | `PATCH /webhooks/{id}` | `WebhookSubscription` |
| `webhooks()->sample(?event)` | `GET /webhooks/sample` | `WebhookEvent` (ilk örnek) |
| `webhooks()->samples(?event)` | `GET /webhooks/sample` | `list<WebhookEvent>` (işlemsel, varsa kampanya) |
| `webhooks()->delete(id)` | `DELETE /webhooks/{id}` | `Deletion` |
| `domains()->list()` | `GET /domains` | `Page<Domain>` (sayfalanmaz, DNS kayıtları yok) |
| `domains()->create(domain)` | `POST /domains` (saatte 30) | `DomainWithRecords` |
| `domains()->get(id)` | `GET /domains/{id}` | `DomainWithRecords` |
| `domains()->verify(id)` | `POST /domains/{id}/verify` (alan adı başına dakikada 20) | `DomainWithRecords` |
| `domains()->delete(id)` | `DELETE /domains/{id}` | `Deletion` |
| `ecommerce()->track(EcommerceEvent\|array)` | `POST /webhooks/ecommerce` | `EcommerceResult` |

**Pazarlama** (yetkiler `contacts:*`, `lists:*`, `segments:read`, `campaigns:*`)

| Yöntem | HTTP | Dönüş |
|---|---|---|
| `contacts()->list(listId, status, search, perPage ≤ 100, page)` | `GET /contacts` | `Page<Contact>` |
| `contacts()->get(id)` | `GET /contacts/{id}` | `Contact` |
| `contacts()->upsert(ContactRequest\|array)` | `POST /contacts` | `Contact` (`created`: yeni mi, güncelleme mi) |
| `contacts()->bulkUpsert(list<ContactRequest\|array>, list<int> $listIds)` | `POST /contacts/bulk` (en çok 1.000) | `ContactBulkResult` |
| `contacts()->update(id, ContactRequest\|array)` | `PUT /contacts/{id}` | `Contact` |
| `contacts()->delete(id)` | `DELETE /contacts/{id}` | `Deletion` |
| `lists()->list(search, perPage ≤ 100, page)` | `GET /lists` | `Page<MailingList>` |
| `lists()->get(id)` | `GET /lists/{id}` | `MailingList` |
| `lists()->create(name, ?description, ?isTacirList)` | `POST /lists` | `MailingList` |
| `lists()->update(id, array $alanlar)` | `PUT /lists/{id}` | `MailingList` |
| `lists()->delete(id)` | `DELETE /lists/{id}` | `Deletion` |
| `segments()->list(search, perPage ≤ 100, page)` | `GET /segments` | `Page<Segment>` |
| `segments()->get(id)` | `GET /segments/{id}` (kurallarıyla) | `Segment` |
| `campaigns()->list(status, search, perPage ≤ 100, page)` | `GET /campaigns` | `Page<Campaign>` |
| `campaigns()->get(id)` | `GET /campaigns/{id}` (istatistikleriyle) | `Campaign` |
| `campaigns()->createDraft(CampaignRequest\|array)` | `POST /campaigns` (yalnızca taslak; gönderim panelden onaylanır) | `Campaign` |
| `campaigns()->update(id, array $alanlar)` | `PUT /campaigns/{id}` (yalnızca taslak; değilse 409 `not_draft`) | `Campaign` |
| `campaigns()->delete(id)` | `DELETE /campaigns/{id}` (yalnızca taslak) | `Deletion` |

Belirtimdeki takma ad uçları (`/email/send`, `/email/batch`, `/email/verify`, `/account`) ve mağaza platformları için anahtarı adreste taşıyan `POST /webhooks/ecommerce/{token}` SDK'da yoktur; asıl uçları kullanın.

```php
use SenderTR\Enum\ConsentSource;
use SenderTR\Enum\ConsentStatus;
use SenderTR\Model\ContactRequest;

$contact = $client->contacts()->upsert(new ContactRequest(
    email: 'alici@example.com',
    firstName: 'Ayşe',
    lastName: 'Yılmaz',
    listIds: [3],
    consentStatus: ConsentStatus::Granted,
    consentSource: ConsentSource::Form,
    consentAt: new DateTimeImmutable(),
));

$contact->id;       // 42
$contact->created;  // true: yeni kişi (201), false: var olan kişi güncellendi (200)
```

### İleti oluşturma: `SendRequest`

`SenderTR\Message\SendRequest` değişmez bir DTO'dur. Adlandırılmış parametrelerle, `SendRequest::builder()` ile ya da API biçimindeki bir diziden (`SendRequest::fromArray()`) oluşturulabilir.

```php
use SenderTR\Enum\Priority;
use SenderTR\Message\Attachment;
use SenderTR\Message\SendRequest;

$request = SendRequest::builder()
    ->to('alici@example.com')
    ->template('siparis-olusturuldu', ['ad' => 'Ayşe', 'siparis_no' => '1001'])
    ->from('bildirim@firmaniz.com.tr', 'Mağaza')
    ->replyTo('destek@firmaniz.com.tr')
    ->attach(Attachment::fromPath('/tmp/fatura-1001.pdf'))
    ->tag('siparis')
    ->metadata(['siparis_id' => 1001])
    ->priority(Priority::Critical)
    ->expiresIn(900)                                  // 60–604800 sn
    ->sendAt(new DateTimeImmutable('+1 hour'))         // en çok 7 gün ileri
    ->build();

$response = $client->messages()->send($request);
```

- `variables` düz anahtarlı bir nesnedir; değerler string, sayı, boolean ya da `null` olabilir (sayı yazıya çevrilir, `true` "1", `false` ve `null` boş yazılır). İç içe dizi/nesne SDK tarafından reddedilir; `siparis.no` gibi düz anahtar kullanın.
- Profilin `defaults` ayarları, istekte boş bırakılan alanları gönderim sırasında doldurur; açıkça verilen değerler (boş `tags` dahil) her zaman kazanır. Bunu elle de yapabilirsiniz: `$request->withProfileDefaults($profile)`.
- Ekler: `Attachment::fromPath($yol)`, `Attachment::fromStream($psr7YaDaKaynak, 'ad.pdf')`, `Attachment::fromContent($hamBaytlar, 'ad.txt')`. İçerik base64'e çevrilir; MIME türü ext-fileinfo varsa dosyadan bulunur.

### Uyarılar ve kuyruğa alınamayan iletiler

İleti kabul edilse de API bir alanı yok saymış ya da bir seçeneği uygulamamış olabilir; bunlar `warnings` listesinde `SenderTR\Response\Warning` (`field`, `message`, toplu işlemlerde `index`) olarak gelir.

```php
$response = $client->messages()->send($request);

foreach ($response->warnings as $uyari) {
    error_log($uyari->field . ': ' . $uyari->message);
}

// cc/bcc/ek içeren istekte yalnızca bazı kopyalar kuyruğa alınamayabilir (yanıt yine 202):
foreach ($response->failedRecipients() as $alici) {
    // $alici->email için YENİ bir Idempotency-Key ile yeniden gönderin
}
```

- `send`/`sendBatch`: `SendResponse::$warnings`, `BatchResponse::$warnings` (`defaults` alanları) ve ileti başına `BatchResult::$warnings`.
- Listeler: `Page::warnings()` (ör. `messages()->list()` içinde `to`, `tag`, `subject` araması son 30 günü kapsar).
- Doğrulama, webhook abonelikleri ve kişiler: dönen nesnenin `warnings` alanı.
- İleti hiç kuyruğa alınamazsa `503 queue_unavailable` (`ServerException`) döner ve ileti **gönderilmez**. Toplu gönderimde böyle bir ileti `success: false`, `error: queue_unavailable` ile gelir; kısmi retli yanıt `Idempotency-Key` ile saklandığı için yalnızca bu iletileri yeni bir anahtarla gönderin.

### Toplu gönderim

```php
$batch = $client->messages()->sendBatch(
    [
        new SendRequest(to: 'a@example.com', variables: ['ad' => 'Ali']),
        new SendRequest(to: 'b@example.com', variables: ['ad' => 'Berna']),
    ],
    defaults: new SendRequest(template: 'hosgeldin', fromEmail: 'bildirim@firmaniz.com.tr'),
);

$batch->accepted;   // kabul edilen ileti sayısı
$batch->rejected;   // reddedilen ileti sayısı
foreach ($batch->rejectedResults() as $result) {
    // $result->index (istekteki sıra), $result->error, $result->message, $result->errors
}
```

API toplu istekte her iletiyi ayrı değerlendirir ve her zaman 200 döner; reddedilen iletiler istisna fırlatmaz, `BatchResponse::$results` içinde `success: false` olarak gelir. 500'den fazla ileti `InvalidArgumentException` fırlatır ve hiçbir istek gönderilmez. Profil varsayılanları `defaults` nesnesine eklenir; `$defaults` içindeki alanlar profil varsayılanlarını, iletideki alanlar ikisini de geçersiz kılar.

Toplu gönderimde (`BatchMessage` şeması) **cc, bcc ve ek yoktur**; API böyle bir isteğin tamamını reddeder. SDK bunu istek göndermeden `InvalidArgumentException` ile bildirir. Bu alanları içeren iletileri `send()` ile tek tek gönderin.

### Alıcı başına gönderim: `sendToEach`

SenderTR API'si ileti başına **tek** bir `to` adresi kabul eder. `sendToEach()` temel isteği her alıcı için kopyalar ve `/send/batch` ile 500'lük parçalar halinde gönderir:

```php
$results = $client->messages()->sendToEach(
    new SendRequest(subject: 'Kasım bülteni', html: $html),
    $aliciAdresleri,           // örneğin 1.001 adres → 500 + 500 + 1
    idempotencyKey: 'bulten-2026-11',
);
```

- Her parçanın kendi `Idempotency-Key`'i vardır: tek parça varsa anahtar olduğu gibi, birden çok parça varsa `bulten-2026-11-0`, `bulten-2026-11-1`, … kullanılır. Bir parça başarısız olursa çağrıyı **aynı anahtarla** tekrarlayın; gönderilmiş parçalar API tarafından yinelenmez. Türetilen anahtar 128 karakteri aşarsa istek göndermeden `InvalidArgumentException` fırlatılır.
- **cc, bcc ve ekler:** `/send/batch` bunları desteklemediği için temel istekte `cc`, `bcc` ya da `attachments` varsa `sendToEach()` istek göndermeden `InvalidArgumentException` fırlatır. Her alıcıya ek ya da kopya gerekiyorsa alıcı başına `send()` çağırın.
- Dönüş: parça başına bir `BatchResponse`; reddedilen iletileri `rejectedResults()` ile kontrol edin.

### Sayfalama: `Page<T>`

```php
$page = $client->messages()->list(status: MessageStatus::Bounced, from: '2026-11-01', perPage: 100);

$page->items();      // yalnızca bu sayfa
$page->meta();       // PageMeta: currentPage, perPage, total, lastPage, from, to
$page->nextPage();   // sonraki sayfa ya da null

foreach ($page as $message) {   // tüm sayfalar, tembel: sonraki sayfa yalnızca sıra ona gelince istenir
    echo $message->id, ' ', $message->status?->value, PHP_EOL;
}
```

`to` (tam alıcı adresi), `tag` ve `subject` süzgeçleri son 30 günde arar: `messages()->list(to: 'alici@example.com', tag: 'siparis')`. Tarih aralığının sonu `to` değil `toDate`'tir.

Sonraki sayfalar belirtimdeki `page` sorgu parametresiyle istenir; başlangıç sayfasını `page:` argümanıyla verebilirsiniz. Sayfalama `meta` nesnesi olmayan listeler (`GET /templates`, `GET /webhooks`) tek sayfadır. Öğelerin taşımadığı ek alanlar (ör. `GET /messages` yanıtındaki `meta.retention_months`) her sayfanın `result()` nesnesinde durur.

### Tipli yanıtlar

- Yanıt nesneleri `SenderTR\Message` (`SendResponse`, `SendRecipient`, `BatchResponse`, `BatchResult`, `Message`, `MessageEvent`, `MessageCancellation`, `RecipientForgetResult`), `SenderTR\Model` (`Stats`, `AccountPlan`, `AccountLimits`, `AccountUsage`, `Template`, `TemplateSummary`, `ContentCheckResult`, `VerificationResult`, `Account`, `Suppression`, `RemovalRequest`, `WebhookSubscription`, `Domain`, `DomainWithRecords`, `DomainRecord`, `DomainChecks`, `DomainYoung`, `Contact`, `ContactBulkResult`, `MailingList`, `Segment`, `Campaign`, `EcommerceResult`, `Deletion` …) ve `SenderTR\Webhook` (`WebhookEvent`) ad alanlarındadır.
- Alan adları belirtimdeki adların camelCase halidir (`message_id` → `messageId`). Belirtimde `date-time` olan alanlar `DateTimeImmutable` olarak gelir; ayrıştırılamayan tarih `null` olur.
- Doğrudan bir işlemden dönen her nesnede `requestId` (`X-Request-Id`) ve API'nin döndürdüğü ham yük `raw` bulunur. Liste öğelerinde `requestId` boştur; sayfanın kimliği `Page::result()->requestId` alanındadır.
- `SendResponse::$recipients`: `to`, her `cc` ve her `bcc` ayrı ileti ve ayrı kredidir; her alıcının kimliği ve durumu (`queued` / `skipped` / `failed` + `reason`) buradadır. `SendResponse::$replayed` ve `BatchResponse::$replayed`, yanıtın aynı `Idempotency-Key` ile verilmiş önceki yanıtın tekrarı olduğunu gösterir (yeni ileti oluşmadı).
- `Message::$status` ve `MessageEvent::$event` enum'dur; SDK'nın bilmediği yeni bir değer gelirse enum alanı `null` olur, ham değer `rawStatus` / `rawEvent` alanında korunur. Diğer nesnelerdeki durum alanları string'dir; karşılaştırma için `SenderTR\Enum` altındaki enum'ları kullanın (`SuppressionReason::tryFrom($s->reason)`).
- Enum'lar: `MessageStatus`, `MessageEventType`, `Priority`, `ConsentStatus` (`onay`, `ret`, `bilinmiyor`), `ConsentSource`, `ContactStatus`, `CampaignStatus`, `MessageType`, `SuppressionReason`, `SuppressionSource`, `RemovalRequestStatus`, `VerificationStatus`, `WebhookEventType`, `EcommerceEventType`.
- `ecommerce()->track()` bazı hataları (ör. `contact_limit_reached`) 202 ve `ok: false` ile alır, çünkü mağaza platformları 4xx/5xx yanıtlarını yeniden dener; `EcommerceResult::$ok` ve `$error` alanlarını kontrol edin.

### Doğrulama ve hesap

`VerificationResult::$code` makine okunur nedendir (`kabul`, `ret`, `sure_doldu`, `sozdizimi` …; yeni kodlar eklenebilir), `$charged` o adres için kredi ya da ücretsiz hak kullanılıp kullanılmadığını söyler. `smtpMessage` yalnızca tanılama metnidir. Toplu doğrulama 45 saniyeye kadar sürebilir ve varsayılan profil zaman aşımı 30 saniyedir: `verifyBulk()` kullanan profilde `timeout` değerini yükseltin (ör. `60`), yoksa kredi düştüğü halde yanıtı kaçırabilirsiniz.

`account()->me()` planı (`plan`), işlemsel gönderim sınırlarını (`limits`; `null` sınırsız) ve sınıra sayılan kullanımı (`usage`) da döner. `can()`, `send` yetkisinin `messages:read` ve `suppressions:read` yetkilerini kapsadığını hesaba katar.

### Alan adları

Yetki `domains`. Alan ekleyin, `records` içindeki DNS kayıtlarını yayımlayın, `verify()` ile denetleyin; `verified` true olunca alan adı gönderime açıktır (bekleyen alan adları saatte bir de kendiliğinden denetlenir).

```php
use SenderTR\Exception\ConflictException;
use SenderTR\Exception\RateLimitException;

$domains = $registry->default()->domains();

$domain = $domains->create('firmaniz.com.tr');
foreach ($domain->records as $kayit) {
    // action: add | update (tek kaydı değiştirin) | merge (hepsini silip bunu yazın) | ok
    printf("%s %s %s  [%s%s]\n", $kayit->type, $kayit->host, $kayit->value, $kayit->action, $kayit->required ? ', zorunlu' : '');
}

// DNS yayıldıktan sonra yoklayın (alan adı başına dakikada 20 istek).
for ($i = 0; $i < 10 && !$domain->verified; $i++) {
    sleep(30);
    try {
        $domain = $domains->verify($domain->id);
    } catch (RateLimitException $e) {
        sleep($e->retryAfter ?? 60);
    }
}

echo $domain->verified ? 'Gönderime açık' : sprintf('DKIM %s, DMARC %s, SPF %s', $domain->checks?->dkim, $domain->checks?->dmarc, $domain->checks?->spf);

try {
    $domains->delete($domain->id);
} catch (ConflictException $e) {   // 409 domain_in_use
    echo $e->details['active_campaigns'], ' kampanya, ', $e->details['smtp_credentials'], ' SMTP kimliği bağlı';
}
```

Hata kodları: 403 `domain_scope_restricted` (anahtarda "tüm alan adları" kapsamı yok; `AuthenticationException`), 404 `domain_not_found`, 409 `domain_exists` ve `domain_in_use` (`ConflictException`), 422 `domain_taken`, `domain_reserved`, `domain_limit_reached` (`ValidationException`). `429 recipient_rate_limited` hatasında `limit` ve `window_minutes` alanları `details` içindedir (`$e->details['window_minutes']`), bekleme süresi `$e->retryAfter`.

## Webhook imzası doğrulama

SenderTR, abone olduğunuz olaylarda sunucunuza `X-SenderTR-Signature: t=<unix>,v1=<hex>` başlığıyla istek gönderir; `v1 = HMAC-SHA256(t + "." + ham gövde, secret)`. `SenderTR\Webhook\WebhookSignature` imzayı sabit zamanlı karşılaştırmayla doğrular ve zaman damgası 5 dakikadan (ayarlanabilir) eski ya da ileri olan istekleri reddeder.

```php
require __DIR__ . '/vendor/autoload.php';

use SenderTR\Exception\WebhookSignatureException;
use SenderTR\Webhook\WebhookSignature;

// secret: webhooks()->create() yanıtında bir kez döner; ortam değişkeninde saklayın.
$verifier = new WebhookSignature(getenv('SENDERTR_WEBHOOK_SECRET'));

$rawBody = file_get_contents('php://input');   // JSON çözmeden önceki ham gövde
try {
    $event = $verifier->parseEvent($rawBody, $_SERVER['HTTP_X_SENDERTR_SIGNATURE'] ?? null);
} catch (WebhookSignatureException) {
    http_response_code(401);
    exit;
}

// $event->id (evt_…) yeniden denemelerde aynıdır: daha önce işlediyseniz yok sayın.
// $event->event: delivered, bounced, opened, clicked, unsubscribed, complained, expired, deferred, failed, domain.verified
// $event->data: WebhookEventData
//   source: transactional | campaign | automation (email, messageId, campaignId, bounceType, url, …)
//   domain.verified: source yoktur; domainId, domain, verifiedAt
http_response_code(200);   // hızlıca 2xx dönün, işi kuyrukta yapın
```

- `WebhookSignature::fromProfile($profile)` yalnızca profilde `webhook_secret` verildiğinde çalışır (`Profile::fromArray()` ile); `EnvProfileResolver` bunu ortamdan okumaz.
- API yalnızca `X-SenderTR-Signature` gönderir; eski `X-Webhook-Signature` başlığı 1 Aralık 2026'da kaldırıldı.
- Teslim en az bir kez yapılır ve sıra garantisi yoktur: `id` ile tekilleştirin, sıralama için `data->timestamp` kullanın.
- `WebhookSignature::sign($secret, $govde, $zaman)` kendi uç noktanızı test etmek için geçerli bir başlık üretir; `webhooks()->sample($olay)` her olay türü için örnek gövde döner.
- Abonelik `410` yanıtında hemen; 5 nihai hata ve ilk hatanın üzerinden en az 30 dakika geçince otomatik kapanır (API davranışı). `webhooks()->update($id, isActive: true)` yeniden açar.

## Hata yönetimi

Tüm istisnalar `SenderTR\Exception\ExceptionInterface`'i uygular. API hataları `SenderTRException` sınıfından türer ve şunları taşır: `errorCode` (hata gövdesindeki `error`), `httpStatus`, `requestId` (`X-Request-Id` başlığı; destek taleplerinde paylaşın) ve `details`: koda özgü ek alanlar (ör. `insufficient_scope` için `required_ability`, `domain_not_allowed` için `allowed_domains`, 402 için `required`/`balance`, günlük limit için `limit`/`used`).

| İstisna | Ne zaman |
|---|---|
| `AuthenticationException` | 401 / 403 |
| `InsufficientCreditException` | 402 |
| `NotFoundException` | 404 |
| `ConflictException` | 409 |
| `IdempotencyKeyReusedException` | 409 + `idempotency_key_reused` (`ConflictException`'dan türer) |
| `IdempotencyInProgressException` | 409 + `idempotency_in_progress`: aynı anahtarlı istek hala işleniyor (`ConflictException`'dan türer) |
| `ValidationException` | 422; `errors` alan başına mesajlar |
| `RateLimitException` | 429; `retryAfter` saniye |
| `ServerException` | 5xx (`queue_unavailable`: ileti kuyruğa alınamadı, gönderilmedi) |
| `SenderTRException` | eşlenmemiş diğer durumlar (ör. 400, 405) |
| `TransportException` | ağ hatası (PSR-18 `NetworkExceptionInterface`) |
| `ProfileNotFoundException` | bilinmeyen profil adı |
| `MultipleRecipientsNotSupportedException` | istemci tarafı: `split_recipients` kapalıyken birden çok To alıcısı |
| `InvalidArgumentException` | geçersiz argüman/yapılandırma/başlık; istek gönderilmeden |
| `WebhookSignatureException` | gelen webhook isteğinin imzası eksik, bozuk, uyuşmuyor ya da süresi geçmiş |

```php
use SenderTR\Exception\InsufficientCreditException;
use SenderTR\Exception\RateLimitException;
use SenderTR\Exception\SenderTRException;
use SenderTR\Exception\ValidationException;

try {
    $client->messages()->send($request);
} catch (ValidationException $e) {
    foreach ($e->errors as $alan => $mesajlar) {
        // $alan: "to", $mesajlar: ["Geçerli bir adres girin."]
    }
} catch (InsufficientCreditException $e) {
    // kredi yükleyin; $e->details['balance'] ?? null
} catch (RateLimitException $e) {
    sleep($e->retryAfter ?? 1);
} catch (SenderTRException $e) {
    error_log(sprintf('SenderTR %s (%s), istek %s', $e->errorCode, $e->httpStatus, $e->requestId));
}
```

## Yeniden deneme ve idempotency

Yeniden deneme **varsayılan olarak kapalıdır**. Profilde `retry.max_attempts` 1'den büyükse:

- **429** her işlem için yeniden denenir; gövdedeki `retry_after` (yoksa `Retry-After` başlığı) kadar beklenir, ikisi de yoksa üstel bekleme. 60 saniyeden uzun bir bekleme (ör. günlük limit) beklenmez, `RateLimitException` hemen fırlatılır.
- **409 `idempotency_in_progress`** (aynı anahtarlı ilk istek hala işleniyor) aynı anahtarla, üstel beklemeyle yeniden denenir.
- **5xx ve ağ hataları** yalnızca `GET` istekleri ile `Idempotency-Key` taşıyan istekler (`POST /send`, `POST /send/batch`) için yeniden denenir. Diğer yazma işlemleri (`/verify`, `/contacts`, …) iki kez işlenmesin diye yeniden denenmez.
- Bekleme: 0,5 sn, 1 sn, 2 sn, … en çok 8 sn.
- Anahtar verilmemişse her mantıksal `send`/`sendBatch` çağrısı için bir `Idempotency-Key` (UUID v4) üretilir ve o çağrının tüm denemelerinde **aynen** gönderilir. Yeni bir çağrı yeni bir anahtar alır.

```php
// Kendi anahtarınızı verin (ör. sipariş numarası): aynı anahtarla 24 saat içinde
// tekrarlanan istek aynı yanıtı döner, ikinci ileti oluşmaz.
$client->messages()->send($request, idempotencyKey: 'siparis-1001-onay');
```

Aynı anahtar farklı bir gövdeyle kullanılırsa API `409 idempotency_key_reused` döner (`IdempotencyKeyReusedException`). Anahtar en çok 128 yazdırılabilir ASCII karakter olmalıdır. `Idempotency-Key` yalnızca `POST /send` ve `POST /send/batch` işlemlerinde gönderilir.

## Genel sözleşme (bu paketin üzerine entegrasyon yazanlar için)

Bu bölüm, paketi bir çerçeveye ya da uygulamaya bağlayan entegrasyonları yazanlar içindir. Buradaki öğelerde aynı alt sürüm içinde (ör. `0.3.x`) yalnızca eklemeler yapılır.

### `SenderTR\Profile`

`readonly` sınıf; alanlar: `name`, `apiKey`, `baseUrl`, `timeout`, `retry` (`RetryConfig`, `maxAttempts`), `defaults` (`ProfileDefaults`: `fromEmail`, `fromName`, `replyTo`, `tags`, `metadata`, `trackOpens`, `trackClicks`, `priority`), `splitRecipients`, `webhookSecret` (null olabilir; `WebhookSignature::fromProfile()` kullanır).

Çerçeve yapılandırmanız `Profile::fromArray()` anahtarlarını aynen kullanmalı:

```php
// config/sendertr.php (Laravel) ya da sendertr.yaml (Symfony) içindeki her profil:
$profiles = [];
foreach ($config['profiles'] as $name => $profileConfig) {
    $profiles[] = Profile::fromArray($name, $profileConfig); // api_key, base_url, timeout, retry.max_attempts, defaults.*, split_recipients, webhook_secret
}
```

### `SenderTR\ProfileResolver`

```php
interface ProfileResolver
{
    /** @throws ProfileNotFoundException */
    public function resolve(string $name): Profile;
}
```

Hazır uygulamalar: `StaticProfileResolver` (Profile listesi ya da `fromConfig(['ad' => [...]])`), `EnvProfileResolver` (`SENDERTR_API_KEY`, `SENDERTR_<AD>_API_KEY`; `EnvProfileResolver::variableName('ad')` değişken adını verir), `ChainProfileResolver` (sırayla dener).

### `SenderTR\Http\HttpClientFactory`

```php
interface HttpClientFactory
{
    public function create(Profile $profile): Psr\Http\Client\ClientInterface;
}
```

Varsayılan uygulama `GuzzleHttpClientFactory`'dir ve profilin `timeout` değerini uygular (ek Guzzle seçenekleri yapıcıya verilebilir). Çerçeve entegrasyonları bunu kendi HTTP istemcileriyle uygulayabilir. Uyulması gerekenler:

- İstemci **her HTTP durumu için** bir yanıt döndürmeli, 4xx/5xx'te istisna fırlatmamalı; ağ hatasında `NetworkExceptionInterface` fırlatmalı.
- İstemci kendisi yeniden denememeli; yeniden deneme ve hata eşleme **yalnızca çekirdektedir**.
- Profilin `timeout` değerini uygulamalı.

```php
// Symfony örneği
final class SymfonyHttpClientFactory implements HttpClientFactory
{
    public function __construct(private HttpClientInterface $http) {}

    public function create(Profile $profile): ClientInterface
    {
        return new Psr18Client($this->http->withOptions(['timeout' => $profile->timeout]));
    }
}

$registry = new ClientRegistry($resolver, 'default', new SymfonyHttpClientFactory($http), $psr17, $psr17, $logger);
```

### `SenderTR\ClientRegistry`

```php
new ClientRegistry(
    ProfileResolver $resolver,
    string $defaultProfile = 'default',
    ?HttpClientFactory $httpClientFactory = null,   // null → GuzzleHttpClientFactory
    ?RequestFactoryInterface $requestFactory = null, // null → guzzlehttp/psr7 HttpFactory
    ?StreamFactoryInterface $streamFactory = null,
    ?LoggerInterface $logger = null,
    ?Sleeper $sleeper = null,                        // testler için (ek parametre)
);

$registry->get(?string $name = null): Client;   // tembel, ada göre önbellekli
$registry->default(): Client;
$registry->using(Profile $profile): Client;     // asla önbelleğe alınmaz
$registry->has(string $name): bool;
$registry->select(?string $explicit, ?string $perMessage): Client; // çözümleme sırası
```

### `SenderTR\Message\SendRequest`

Değişmez DTO + `SendRequest::builder()` / `toBuilder()`; `fromArray()` / `toArray()` API biçimindedir; `withProfileDefaults(Profile)` açık değerleri korur; `withTo(string)` kopya döndürür.

### `SenderTR\Mail\HeaderOptions`

E-postadaki `X-SenderTR-*` başlıklarını (büyük/küçük harf duyarsız) tipli gönderim seçeneklerine çevirir. E-posta taşıyıcısı yazan entegrasyonlar bunu kullanırsa ileti başına seçenekler her yerde aynı davranır.

| Başlık | Değer | Alan |
|---|---|---|
| `X-SenderTR-Profile` | profil adı | `profile` |
| `X-SenderTR-Template` | şablon anahtarı | `template` |
| `X-SenderTR-Variables` | string değerli JSON nesnesi, ör. `{"ad":"Ayşe"}` | `variables` |
| `X-SenderTR-Priority` | `normal` \| `critical` | `priority` |
| `X-SenderTR-Send-At` | saat dilimli ISO 8601, ör. `2026-11-10T09:30:00+03:00` | `sendAt` |
| `X-SenderTR-Expires-In` | 60–604800 sn | `expiresIn` |
| `X-SenderTR-Track-Opens` | `true`/`false` (`1`/`0`, `yes`/`no`, `on`/`off`) | `trackOpens` |
| `X-SenderTR-Track-Clicks` | aynı | `trackClicks` |
| `X-SenderTR-Idempotency-Key` | en çok 128 karakter | `idempotencyKey` |

Geçersiz değer, tekrarlanan başlık ya da bilinmeyen bir `X-SenderTR-*` başlığı (ör. yazım hatası `X-SenderTR-Tempalte`) açık bir `InvalidArgumentException` fırlatır. `headersToStrip`, göndermeden önce **silinmesi gereken** başlık adlarını verildiği yazımla listeler.

```php
// Bir çerçeve taşıyıcısında
$options = HeaderOptions::fromHeaders($headers); // ['Ad' => 'değer'] ya da ['Ad: değer', ...] (wp_mail)
foreach ($options->headersToStrip as $name) {
    $headers->remove($name);
}

$request = $options->applyTo($sendRequestFromEmail);   // başlık değerleri kazanır
$client = $registry->select($explicitProfile, $options->profile);
$outcome = $client->messages()->sendToRecipients($request, $toAddresses, $options->idempotencyKey);
```

### Çoklu alıcı kuralı

Tüketiciler bu kuralı kendileri yazmamalı, `Messages::sendToRecipients()` çağırmalıdır:

- Tek To alıcısı → `send()`; `SendOutcome::$response` dolu.
- Birden çok alıcı ve profilde `split_recipients: true` → `sendToEach()`; `SendOutcome::$batches` (`list<BatchResponse>`) dolu, `isSplit()` true, `rejectedCount()` reddedilen ileti sayısı. Bu yolda cc, bcc ve ek kullanılamaz (`InvalidArgumentException`).
- Birden çok alıcı, `split_recipients` kapalı → `MultipleRecipientsNotSupportedException` (istek gönderilmez).

```php
$outcome = $client->messages()->sendToRecipients($base, ['a@example.com', 'b@example.com']);

if ($outcome->isSplit()) {
    foreach ($outcome->batches as $batch) { /* $batch->accepted, $batch->rejectedResults() */ }
} else {
    $messageId = $outcome->response->id;
}
```

### `SenderTR\Testing\FakeHttpClientFactory`

Aşağıda anlatılıyor; entegrasyonunuzun kullanıcıya dönük sahtelerini bunun üzerine kurabilirsiniz.

## FakeHttpClientFactory ile test

`FakeHttpClientFactory`, kaydeden bir PSR-18 istemcisi döndüren bir `HttpClientFactory`'dir. Hiçbir istek ağa çıkmaz.

```php
use SenderTR\ClientRegistry;
use SenderTR\StaticProfileResolver;
use SenderTR\Testing\FakeHttpClientFactory;
use SenderTR\Testing\RecordedRequest;

$fake = new FakeHttpClientFactory();
$registry = new ClientRegistry(
    StaticProfileResolver::fromConfig(['default' => ['api_key' => 'test'], 'pazarlama' => ['api_key' => 'test2']]),
    httpClientFactory: $fake,
);

// Sıradaki yanıtlar (sırayla; bir profile özel kuyruk önce kullanılır)
$fake->queueResponse(202, ['success' => true, 'id' => 'msg_1', 'status' => 'queued']);
$fake->queueError(422, 'validation_failed', 'Geçersiz', ['errors' => ['to' => ['Hatalı adres']]]);
$fake->queueNetworkError('Connection refused', profile: 'pazarlama');

// ... test edilen kod ...

$fake->assertSent(fn (RecordedRequest $r) => $r->is('POST', '/send') && $r->json()['to'] === 'alici@example.com');
$fake->assertSentWithProfile('pazarlama');
$fake->assertSentCount(2);
$fake->assertNothingSent();

$fake->requests('pazarlama');   // profil başına geçmiş
$fake->lastRequest()?->header('Idempotency-Key');
```

Kuyruk boşsa SDK'nın uyguladığı 54 işlemin her biri için belirtimdeki şemaya uygun bir varsayılan yanıt döner: `POST /send` → `msg_fake_…` kimlikli 202, `POST /send/batch` → her iletiyi kabul eden yanıt, listeler → boş sayfa, oluşturma işlemleri → gönderilen alanları yansıtan kayıt, `GET /suppressions/{email}` → 404 `not_suppressed`. Takma ad uçları ve belgelenmemiş yollar 404 alır. Doğrulamalar PHPUnit kullanır (`phpunit/phpunit` kurulu olmalı). Yeniden denemeleri beklemeden test etmek için `SenderTR\Testing\FakeSleeper`'ı `ClientRegistry`'nin `sleeper` parametresine verin.

## API anahtarı güvenliği

- API anahtarı hiçbir zaman günlüğe yazılmaz (PSR-3 günlükleyiciye yalnızca yöntem, yol, durum, istek kimliği ve deneme sayısı gider), istisnalara konmaz.
- `Profile`, `Client`, `ClientRegistry` ve `EnvProfileResolver` `var_dump()`/`print_r()` çıktısında anahtarı `[redacted]` gösterir; `json_encode($profile)` da maskelidir. Webhook imza anahtarı da `WebhookSubscription` ve `WebhookSignature` dökümlerinde maskelenir.
- Anahtar parametreleri `#[\SensitiveParameter]` ile işaretlidir.
- İstisnalar istek başlığı ya da istek nesnesi taşımaz; yığın izlerinde fonksiyon argümanı bulunmaz. Ağ hatasında özgün PSR-18 istisnası (isteği referans aldığı için) zincirlenmez; sınıf adı `TransportException::$clientExceptionClass` alanında, mesajı istisna mesajında korunur.

## Geliştirme

Tüm PHP ve Composer komutları Podman konteynerlerinde çalışır; ana makinedeki `php`/`composer` kullanılmaz.

```bash
make image PHP=8.4     # localhost/sendertr-php:8.4 imajı (PHP CLI + Composer + pcov)
make install           # vendor/ (PHP 8.3, en yüksek bağımlılıklar)
make validate          # composer validate --strict
make cs                # PHP-CS-Fixer, PER-CS 2.0 (yalnızca denetim)
make stan              # PHPStan seviye 9 + strict-rules
make test PHP=8.5      # en yüksek bağımlılıklar + PHPUnit (--network=none)
make lowest PHP=8.3    # en düşük bağımlılıklar + PHPUnit (--network=none)
make audit             # composer audit
make spec-drift        # canlı OpenAPI belirtimi kayıtlı kopyayla aynı mı
make ci                # hepsi, tüm PHP sürümleriyle
```

Her matris hücresi bağımlılıklarını kendi `.build/<php>-<deps>/` dizinine çözer, varsayılan `vendor/` dizinine dokunmaz. Composer önbelleği `sendertr-php-composer-cache` adlı Podman biriminde tutulur. Kapsam pcov ile toplanır ve raporlanır.

**Belirtim güncellendiğinde:** `make spec-drift` haftalık iş akışında kırmızıya döner. Yeni belirtimi `resources/openapi/<info.version>.json` olarak kaydedip SHA-256'sını `.sha256` dosyasına yazın, `Makefile` içindeki `SPEC_VERSION` ile `Client::API_SPEC_VERSION` değerlerini güncelleyin ve `make test` çalıştırın. `tests/Unit/SpecConformanceTest.php` belirtimdeki her işlemin uygulandığını (ya da bilinçli olarak dışarıda bırakıldığını), her yanıt alanının DTO'da karşılığı olduğunu, enum değerlerini ve istek alanlarını denetler; SDK'nın geride kaldığı yeri gösterir.

## Lisans

MIT. Bkz. [LICENSE](LICENSE). Güvenlik bildirimleri için [SECURITY.md](SECURITY.md).
