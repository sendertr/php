# sendertr/php

SenderTR işlemsel ve pazarlama e-posta API'si için çerçeveden bağımsız PHP SDK'sı.

- PHP 8.3, 8.4 ve 8.5
- Varsayılan HTTP istemcisi Guzzle; istenirse herhangi bir PSR-18 istemcisi (PSR-17 fabrikalarıyla) kullanılabilir
- İsteğe bağlı PSR-3 günlükleyici
- Yalnızca [OpenAPI belirtiminde](https://docs.sendertr.com/openapi.json) (v1.1.0) tanımlı 25 işlem; SMTP yok
- Symfony, Laravel ya da WordPress bağımlılığı yok

Bu paket, `sendertr/php-symfony`, `sendertr/php-laravel` ve `sendertr/php-wordpress` paketlerinin temelidir. Bu paketlerin dayandığı genel sözleşme [aşağıda](#genel-sözleşme-aşağı-akış-paketleri-için) ayrıntılı olarak anlatılıyor.

> SenderTR API'si beta aşamasındadır; paket sürümleri `0.x` olarak kalır. `0.1.x` içinde yalnızca geriye uyumlu eklemeler yapılır, kırıcı değişiklikler `0.2.0` ve bir UPGRADE notuyla gelir.

## İçindekiler

- [Kurulum](#kurulum)
- [Hızlı başlangıç](#hızlı-başlangıç)
- [Profiller: dört kullanım seviyesi](#profiller-dört-kullanım-seviyesi)
- [Kaynaklar (tüm işlemler)](#kaynaklar-tüm-işlemler)
- [Hata yönetimi](#hata-yönetimi)
- [Yeniden deneme ve idempotency](#yeniden-deneme-ve-idempotency)
- [Genel sözleşme (aşağı akış paketleri için)](#genel-sözleşme-aşağı-akış-paketleri-için)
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
use SenderTR\ClientRegistry;
use SenderTR\EnvProfileResolver;
use SenderTR\Message\SendRequest;

$sendertr = (new ClientRegistry(new EnvProfileResolver()))->default();

$response = $sendertr->messages()->send(new SendRequest(
    to: 'ayse@example.com',
    subject: 'Siparişiniz alındı',
    html: '<p>Merhaba Ayşe, siparişiniz yola çıktı.</p>',
    fromEmail: 'siparis@magaza.com.tr',
));

echo $response->id;     // msg_01K6PZ3Q9E8W2V7XJ4N0B5C8RD
echo $response->status; // queued
```

## Profiller: dört kullanım seviyesi

Bir **profil**, tek bir SenderTR API anahtarı ve onun ayarlarıdır (`SenderTR\Profile`). Profil adları dört paketin (bu çekirdek, Symfony, Laravel, WordPress) tamamında ortaktır ve çekirdek bir ada pakete özgü bir anlam yüklemez.

> **Ad önerisi:** Profillerinize, kullanıcıların SenderTR panelinde gördüğü gönderim hesabı adlarını verin (ör. panelde "transactional" ve "pazarlama" adlı iki gönderim hesabı varsa profiller de `transactional` ve `pazarlama` olsun). Böylece aynı ad Laravel yapılandırmasında, Symfony'de ve WordPress eklentisinde aynı hesabı gösterir.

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
| `webhook_secret` | string | `null` | İleride webhook imza doğrulaması için ayrıldı; şu an kullanılmıyor |

Bilinmeyen üst düzey anahtarlar yok sayılır (çerçeveler kendi ayarlarını yanına koyabilsin diye); `defaults` altındaki bilinmeyen anahtarlar ise yazım hatası olarak `InvalidArgumentException` fırlatır.

```php
use SenderTR\Profile;

$profile = Profile::fromArray('transactional', [
    'api_key' => $_ENV['SENDERTR_TRANSACTIONAL_API_KEY'],
    'timeout' => 10,
    'retry' => ['max_attempts' => 3],
    'defaults' => [
        'from_email' => 'noreply@magaza.com.tr',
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

Her `Client` aşağıdaki kaynakları sunar. Belirtimde yanıt şeması tanımlanmamış işlemler alan adı tahmin edilmeden `SenderTR\Response\Result` (çözümlenmiş yük) döndürür; liste işlemleri `SenderTR\Response\Page` döndürür.

| Yöntem | HTTP | Dönüş |
|---|---|---|
| `messages()->send(SendRequest, ?idempotencyKey)` | `POST /send` | `SendResponse` |
| `messages()->sendBatch(list<SendRequest>, ?SendRequest $defaults, ?idempotencyKey)` | `POST /send/batch` (en çok 500) | `Result` |
| `messages()->sendToEach(SendRequest $base, list<string> $recipients, ?idempotencyKey)` | `POST /send/batch`, 500'lük parçalar | `list<Result>` |
| `messages()->sendToRecipients(SendRequest $base, list<string> $recipients, ?idempotencyKey)` | çoklu alıcı kuralı | `SendOutcome` |
| `messages()->list(status, from, toDate, perPage ≤ 100)` | `GET /messages` | `Page<Message>` |
| `messages()->get(id)` | `GET /messages/{id}` | `Message` (olaylarıyla) |
| `messages()->cancel(id)` | `DELETE /messages/{id}` | `Result` |
| `templates()->list()` | `GET /templates` | `Page<array>` |
| `templates()->create(Template\|array)` | `POST /templates` | `Result` |
| `templates()->get(key)` | `GET /templates/{key}` | `Result` |
| `templates()->newVersion(key, Template\|array)` | `PUT /templates/{key}` | `Result` |
| `templates()->delete(key)` | `DELETE /templates/{key}` | `Result` |
| `templates()->activate(key, version)` | `POST /templates/{key}/activate/{version}` | `Result` |
| `verify(email)` | `POST /verify` (1 kredi) | `Result` |
| `checkContent(array)` | `POST /check/content` | `Result` |
| `account()->me()` | `GET /me` | `Result` |
| `webhooks()->list()` | `GET /webhooks` | `Page<array>` |
| `webhooks()->create(array)` | `POST /webhooks` | `Result` (secret yalnızca bu yanıtta bir kez döner) |
| `contacts()->list()` | `GET /contacts` | `Page<array>` |
| `contacts()->upsert(Contact\|array)` | `POST /contacts` | `Result` |
| `contacts()->update(id, Contact\|array)` | `PUT /contacts/{id}` | `Result` |
| `contacts()->delete(id)` | `DELETE /contacts/{id}` | `Result` |
| `lists()->list()` | `GET /lists` | `Page<array>` |
| `lists()->create(array)` | `POST /lists` | `Result` |
| `segments()->list()` | `GET /segments` | `Page<array>` |
| `campaigns()->list()` | `GET /campaigns` | `Page<array>` |
| `campaigns()->createDraft(array)` | `POST /campaigns` | `Result` |

Belirtimde istek gövdesi tanımlanmamış işlemler (`checkContent`, `webhooks()->create`, `lists()->create`, `campaigns()->createDraft`, `templates()->newVersion`, `contacts()->update`) verdiğiniz diziyi olduğu gibi JSON olarak gönderir. Ayrıntılar için [OPEN_QUESTIONS.md](OPEN_QUESTIONS.md).

### İleti oluşturma: `SendRequest`

`SenderTR\Message\SendRequest` değişmez bir DTO'dur. Adlandırılmış parametrelerle, `SendRequest::builder()` ile ya da API biçimindeki bir diziden (`SendRequest::fromArray()`) oluşturulabilir.

```php
use SenderTR\Enum\Priority;
use SenderTR\Message\Attachment;
use SenderTR\Message\SendRequest;

$request = SendRequest::builder()
    ->to('ayse@example.com')
    ->template('siparis-olusturuldu', ['ad' => 'Ayşe', 'siparis_no' => '1001'])
    ->from('siparis@magaza.com.tr', 'Mağaza')
    ->replyTo('destek@magaza.com.tr')
    ->attach(Attachment::fromPath('/tmp/fatura-1001.pdf'))
    ->tag('siparis')
    ->metadata(['siparis_id' => 1001])
    ->priority(Priority::Critical)
    ->expiresIn(900)                                  // 60–604800 sn
    ->sendAt(new DateTimeImmutable('+1 hour'))         // en çok 7 gün ileri
    ->build();

$response = $client->messages()->send($request);
```

- `variables` değerleri yalnızca **string** olabilir (belirtim böyle tanımlar).
- Profilin `defaults` ayarları, istekte boş bırakılan alanları gönderim sırasında doldurur; açıkça verilen değerler (boş `tags` dahil) her zaman kazanır. Bunu elle de yapabilirsiniz: `$request->withProfileDefaults($profile)`.
- Ekler: `Attachment::fromPath($yol)`, `Attachment::fromStream($psr7YaDaKaynak, 'ad.pdf')`, `Attachment::fromContent($hamBaytlar, 'ad.txt')`. İçerik base64'e çevrilir; MIME türü ext-fileinfo varsa dosyadan bulunur.

### Toplu gönderim

```php
$result = $client->messages()->sendBatch(
    [
        new SendRequest(to: 'a@example.com', variables: ['ad' => 'Ali']),
        new SendRequest(to: 'b@example.com', variables: ['ad' => 'Berna']),
    ],
    defaults: new SendRequest(template: 'hosgeldin', fromEmail: 'merhaba@magaza.com.tr'),
);

$result->payload; // API'nin döndürdüğü ham yanıt (accepted / rejected / results[])
```

500'den fazla ileti `InvalidArgumentException` fırlatır ve hiçbir istek gönderilmez. Profil varsayılanları `defaults` nesnesine eklenir; `$defaults` içindeki alanlar profil varsayılanlarını, iletideki alanlar ikisini de geçersiz kılar.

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
- **Dikkat (cc/bcc):** temel istek değiştirilmeden kopyalanır. Temel istekte `cc` ya da `bcc` varsa, bu adresler **her To alıcısı için bir kopya** alır (100 alıcı → `bcc` adresine 100 ileti). Gerekmiyorsa `cc`/`bcc` alanlarını boş bırakın.

### Sayfalama: `Page<T>`

```php
$page = $client->messages()->list(status: MessageStatus::Bounced, from: '2026-11-01', perPage: 100);

$page->items();      // yalnızca bu sayfa
$page->meta();       // PageMeta: currentPage, perPage, total, lastPage
$page->nextPage();   // sonraki sayfa ya da null

foreach ($page as $message) {   // tüm sayfalar, tembel: sonraki sayfa yalnızca sıra ona gelince istenir
    echo $message->id, ' ', $message->status?->value, PHP_EOL;
}
```

Sonraki sayfalar `page` sorgu parametresiyle istenir (belirtimde yazılı değil; bkz. OPEN_QUESTIONS.md). `meta` yoksa yanıt tek sayfa sayılır.

### Tipli yanıtlar

- `SendResponse`: `success`, `id`, `messageId`, `status`, `priority`, `expiresAt`, `requestId`, `raw`
- `Message`: `status` (`MessageStatus` enum), `events` (`list<MessageEvent>`, `event` alanı `MessageEventType` enum), SMTP ve geri dönme alanları, `raw`
- Enum'lar: `MessageStatus`, `MessageEventType`, `Priority`, `ConsentStatus` (`onay`, `ret`, `bilinmiyor`). SDK'nın bilmediği yeni bir değer gelirse enum alanı `null` olur, ham değer `rawStatus` / `rawEvent` alanında korunur.
- `Result`: `payload`, `statusCode`, `requestId`, `get($anahtar)`, `has($anahtar)`, `toArray()`

## Hata yönetimi

Tüm istisnalar `SenderTR\Exception\ExceptionInterface`'i uygular. API hataları `SenderTRException` sınıfından türer ve şunları taşır: `errorCode` (hata zarfındaki `error`), `httpStatus` ve `requestId` (`X-Request-Id` başlığı; destek taleplerinde paylaşın).

| İstisna | Ne zaman |
|---|---|
| `AuthenticationException` | 401 / 403 |
| `InsufficientCreditException` | 402 |
| `NotFoundException` | 404 |
| `ConflictException` | 409 |
| `IdempotencyKeyReusedException` | 409 + `idempotency_key_reused` (`ConflictException`'dan türer) |
| `ValidationException` | 422; `errors` alan başına mesajlar |
| `RateLimitException` | 429; `retryAfter` saniye |
| `ServerException` | 5xx |
| `SenderTRException` | eşlenmemiş diğer durumlar (ör. 400, 405) |
| `TransportException` | ağ hatası (PSR-18 `NetworkExceptionInterface`) |
| `ProfileNotFoundException` | bilinmeyen profil adı |
| `MultipleRecipientsNotSupportedException` | istemci tarafı: `split_recipients` kapalıyken birden çok To alıcısı |
| `InvalidArgumentException` | geçersiz argüman/yapılandırma/başlık; istek gönderilmeden |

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
    // kredi yükleyin
} catch (RateLimitException $e) {
    sleep($e->retryAfter ?? 1);
} catch (SenderTRException $e) {
    error_log(sprintf('SenderTR %s (%s), istek %s', $e->errorCode, $e->httpStatus, $e->requestId));
}
```

## Yeniden deneme ve idempotency

Yeniden deneme **varsayılan olarak kapalıdır**. Profilde `retry.max_attempts` 1'den büyükse:

- **429** her işlem için yeniden denenir; `retry_after` saniye kadar beklenir (yoksa üstel bekleme). 60 saniyeden uzun bir `retry_after` beklenmez, `RateLimitException` hemen fırlatılır.
- **5xx ve ağ hataları** yalnızca `GET` istekleri ile `Idempotency-Key` taşıyan istekler (`POST /send`, `POST /send/batch`) için yeniden denenir. Diğer yazma işlemleri (`/verify`, `/contacts`, …) iki kez işlenmesin diye yeniden denenmez.
- Bekleme: 0,5 sn, 1 sn, 2 sn, … en çok 8 sn.
- Anahtar verilmemişse her mantıksal `send`/`sendBatch` çağrısı için bir `Idempotency-Key` (UUID v4) üretilir ve o çağrının tüm denemelerinde **aynen** gönderilir. Yeni bir çağrı yeni bir anahtar alır.

```php
// Kendi anahtarınızı verin (ör. sipariş numarası): aynı anahtarla 24 saat içinde
// tekrarlanan istek aynı yanıtı döner, ikinci ileti oluşmaz.
$client->messages()->send($request, idempotencyKey: 'siparis-1001-onay');
```

Aynı anahtar farklı bir gövdeyle kullanılırsa API `409 idempotency_key_reused` döner (`IdempotencyKeyReusedException`). Anahtar en çok 128 yazdırılabilir ASCII karakter olmalıdır. `Idempotency-Key` yalnızca `POST /send` ve `POST /send/batch` işlemlerinde gönderilir.

## Genel sözleşme (aşağı akış paketleri için)

Bu bölüm `sendertr/php-symfony`, `sendertr/php-laravel`, `sendertr/php-wordpress` ve benzeri entegrasyonları yazanlar içindir. Buradaki her öğe `0.1.0` ile gelir; `0.1.x` içinde yalnızca eklemeler yapılır.

### `SenderTR\Profile`

`readonly` sınıf; alanlar: `name`, `apiKey`, `baseUrl`, `timeout`, `retry` (`RetryConfig`, `maxAttempts`), `defaults` (`ProfileDefaults`: `fromEmail`, `fromName`, `replyTo`, `tags`, `metadata`, `trackOpens`, `trackClicks`, `priority`), `splitRecipients`, `webhookSecret` (null olabilir, ileride kullanılmak üzere ayrıldı).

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

Varsayılan uygulama `GuzzleHttpClientFactory`'dir ve profilin `timeout` değerini uygular (ek Guzzle seçenekleri yapıcıya verilebilir). Çerçeve paketleri bunu kendi HTTP istemcileriyle uygular. Uyulması gerekenler:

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

E-postadaki `X-SenderTR-*` başlıklarını (büyük/küçük harf duyarsız) tipli gönderim seçeneklerine çevirir. Symfony taşıyıcısı ve WordPress eklentisi bunu kullanır; böylece ileti başına seçenekler her yerde aynı davranır.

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
- Birden çok alıcı ve profilde `split_recipients: true` → `sendToEach()`; `SendOutcome::$batches` dolu, `isSplit()` true.
- Birden çok alıcı, `split_recipients` kapalı → `MultipleRecipientsNotSupportedException` (istek gönderilmez).

```php
$outcome = $client->messages()->sendToRecipients($base, ['a@example.com', 'b@example.com']);

if ($outcome->isSplit()) {
    foreach ($outcome->batches as $batch) { /* $batch->payload */ }
} else {
    $messageId = $outcome->response->id;
}
```

### `SenderTR\Testing\FakeHttpClientFactory`

Aşağıda anlatılıyor; Laravel'in `SenderTR::fake()` gibi kullanıcıya dönük sahteleri bunun üzerine kurulur.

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
$fake->queueResponse(202, ['id' => 'msg_1', 'status' => 'queued']);
$fake->queueError(422, 'validation_failed', 'Geçersiz', ['errors' => ['to' => ['Hatalı adres']]]);
$fake->queueNetworkError('Connection refused', profile: 'pazarlama');

// ... test edilen kod ...

$fake->assertSent(fn (RecordedRequest $r) => $r->is('POST', '/send') && $r->json()['to'] === 'ayse@example.com');
$fake->assertSentWithProfile('pazarlama');
$fake->assertSentCount(2);
$fake->assertNothingSent();

$fake->requests('pazarlama');   // profil başına geçmiş
$fake->lastRequest()?->header('Idempotency-Key');
```

Kuyruk boşsa belgelenmiş uç noktalar için varsayılan yanıtlar döner (`POST /send` → `msg_fake_…` kimlikli 202, listeler → boş sayfa, diğerleri → belgelenen durum kodu ve `{}`); belgelenmemiş bir yol 404 alır. Doğrulamalar PHPUnit kullanır (`phpunit/phpunit` kurulu olmalı). Yeniden denemeleri beklemeden test etmek için `SenderTR\Testing\FakeSleeper`'ı `ClientRegistry`'nin `sleeper` parametresine verin.

## API anahtarı güvenliği

- API anahtarı hiçbir zaman günlüğe yazılmaz (PSR-3 günlükleyiciye yalnızca yöntem, yol, durum, istek kimliği ve deneme sayısı gider), istisnalara konmaz.
- `Profile`, `Client`, `ClientRegistry` ve `EnvProfileResolver` `var_dump()`/`print_r()` çıktısında anahtarı `[redacted]` gösterir; `json_encode($profile)` da maskelidir.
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

## Lisans

MIT. Bkz. [LICENSE](LICENSE). Güvenlik bildirimleri için [SECURITY.md](SECURITY.md).
