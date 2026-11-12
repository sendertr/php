# Güvenlik politikası

## Desteklenen sürümler

SenderTR API'si beta aşamasındadır. Güvenlik düzeltmeleri yalnızca en son `0.x` ara sürümüne (şu an `0.1.x`) yapılır.

| Sürüm | Destekleniyor |
|---|---|
| 0.1.x | Evet |

## Güvenlik açığı bildirme

Bir güvenlik açığı bulduğunuzu düşünüyorsanız lütfen herkese açık bir hata kaydı (issue) ya da çekme isteği (pull request) **açmayın**. Bunun yerine **destek@sendertr.com** adresine e-posta gönderin ve konu satırına `[GÜVENLİK] sendertr/php` yazın.

Bildiriminizde şunlara yer verin:

- etkilenen paket sürümü ve PHP sürümü,
- açığın açıklaması ve olası etkisi,
- yeniden üretme adımları ya da kavram kanıtı,
- varsa önerdiğiniz düzeltme.

Bildirimin alındığını en geç 3 iş günü içinde doğrularız ve sizi düzeltme süreci hakkında bilgilendiririz. Düzeltme yayımlanana kadar açığı gizli tutmanızı rica ederiz; dilerseniz düzeltme notunda adınıza teşekkür ederiz.

**Bildirimlere gerçek API anahtarı eklemeyin.** Yanlışlıkla bir anahtar paylaştıysanız SenderTR panelinden hemen iptal edip yenisini üretin.

## Bu paketin güvenlik önlemleri

- API anahtarı günlüğe yazılmaz, istisnalara konmaz; `var_dump()`, `print_r()` ve `json_encode()` çıktılarında maskelenir.
- Anahtar parametreleri `#[\SensitiveParameter]` ile işaretlidir; SDK istisnalarının yığın izleri fonksiyon argümanı ve istek başlığı taşımaz.
- Depoda ve CI'da gerçek API anahtarı bulunmaz.
- `composer audit` her gönderimde (push) ve haftalık olarak çalışır; herhangi bir güvenlik bildirimi derlemeyi başarısız kılar. Dependabot bağımlılıkları haftalık denetler.
