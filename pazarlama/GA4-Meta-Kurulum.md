# GA4 ve Meta Pixel Kurulum

## GA4
1. GA4 property oluştur.
2. Web data stream ekle.
3. Measurement ID'sini `tanitim.php` içine `G-XXXXXXXXXX` olarak ekle.
4. `demo_form_submit` event'ini demo-talep.php başarılı kayıt sonrası tetikle.
5. Analytics danısma > conversions olarak `demo_form_submit` işaretle.

## Meta Pixel
1. Meta Events Manager'dan Pixel oluştur.
2. Pixel ID'sini tanıtım sayfasına ekle.
3. Başarılı demo talebinde `Lead` event tetikle.
4. Opt-out/çerez metni ekle.

## Ölçüm
- Demo talebi = unique_form_submit
- Potansiyel müşteriye dönüşüm = Lead
- Satış = offline conversion veya CRM pipeline stage
