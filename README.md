# Demirtas Yapi Market / YapiRota

## Mimari
- PHP 8 + MySQL/MariaDB, server-rendered PHP, PDO prepared statements
- Rol tabanli yetkilendirme: patron, muhasebe, depo, satisci
- Oturum, CSRF, session cookie ve parola hash korumalari
- Transfer, cari, vade raporu ve veri staging katmani mevcut

## Kurulum
1. XAMPP/Apache ve MySQL'i baslatin.
2. `config/database.local.php` icindeki veri tabani bilgilerini ayarlayin.
3. Mevcut SQL dosyasini MySQL'e uygulayin; sonra `database/demirtas_core_additions.sql` dosyasini calistirin.
4. Lokal adres: `http://127.0.0.1/demirtas-yapi-market/login.php`
5. Yetkili kullanici ayarlarini guvenli sekilde olusturun.

## Mobil Android
- `yapirota_mobile/` Flutter projesi Android 35 üzerinde derlenmiştir.
- Teslim APK: `pazarlama/YapiRota-Saha.apk`
- Uygulamada Sunucu adresi ayarlanabilir; fiziksel cihazdan örnek `http://192.168.x.x/demirtas-yapi-market`.
- Kullanıcı adı ve parola uygulama oturumunu oluşturur; idempotency key ile çift kayıt önlenir.

## Veri Aktarimi
- Kaynak dosyalar degistirilmez.
- `database/demirtas_staging_import.sql` ham/veri inceleme satirlarini staging olarak tasir.
- Manuel inceleme satirlari onaya kadar uretim tablolarina aktarilmaz.
- Tekrarlayan kod, VKN/TCKN ve barkodlar otomatik birlestirilmez.
- Import batch hash ve `source_key` ile idempotent calisir.

## Varsayimlar
- TL varsayilan para birimidir; EUR yalnizca kaynakta aciksa kullanilir.
- Belirsiz tarihler, gecersiz tutarlar ve eksik kodlar tahmin edilmeden manuel incelemeye gider.
- Satış fiyatı kaynakta aksi belirtilmedikçe KDV hariç kabul edilir.

## Tamamlanmayan Alanlar
- Mobil APK ve offline sync; kanitli host/otomatik build ortami bulunmadigi icin bu teslimde tamamlanmadi.
- Gercek HTTPS/Google Ads/Meta campaign and GitHub publish environment-specific and require credentials.
