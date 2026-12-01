# 72 Saatlik Aday Projesi — Teslim Özeti

## E-posta

**Konu:** YapıRota — Yazılım ve Pazarlama Teslim Durumu

Merhaba,

Demirtaş Yapı Market değerlendirme projesindeki yazılım ve pazarlama çalışmalarımızın güncel teslim durumunu paylaşıyoruz.

**GitHub deposu:** https://github.com/sudenazzk/demirtas-yapi-market  
**Canlı sistem / tanıtım adresi:** Yerel XAMPP ortamında erişilebilir; gerçek domain/HTTPS canlı yayın bilgisi henüz bulunmuyor.

### Deneme kullanıcıları

| Rol | Kullanıcı adı | Parola |
|---|---|---|
| Patron | `patron.demo` | `Patron12345!` |
| Muhasebe | `muhasebe.demo` | `Muhasebe12345!` |
| Depo | `depo.demo` | `Depo123456!` |
| Satışçı | `satisci.demo` | `Satisci12345!` |

Lokal giriş adresi: `http://127.0.0.1/demirtas-yapi-market/login.php`

### Yazılım — başlık durumu

Tamamlanan veya büyük ölçüde tamamlanan modüller:

- Altyapı, kullanıcılar, güvenlik ve işlem kayıtları
- Müşteri ve tedarikçi cari hesapları
- Cari ekstre ve yazdır/PDF görünümü
- Cari yaşlandırma raporu
- İki depo, depo transferi ve geriye dönük stok hareketleri
- Kritik stok raporu
- Sipariş oluşturma ve risk limitine göre patron onay akışı
- Kısmi sevk, satır/genel iskonto ve karışık KDV hesaplama
- Fatura kesildiğinde stok düşüşü ve cari borçlandırma
- Nakit, EFT, kredi kartı ve çek tahsilatları
- Eski Excel verisinin staging katmanı ve idempotent aktarım
- Manuel inceleme ve aktarım raporu
- Ürün ve kullanıcı/depo yönetimi
- Patron paneli temel metrikleri
- Android Flutter release APK
- PWA manifest, service worker ve offline sipariş kuyruğu altyapısı
- Temel UBL-TR XML çıktısı
- Yapay zekâ için salt okunur doğal dil sorguları
- Otomatik PHP hesaplama testleri

Tamamen bitmeyen veya canlı doğrulama bekleyenler:

- Gerçek domain üzerinde HTTPS canlı yayın
- Android APK'nın imzalı mağaza dağıtımı ve fiziksel cihaz yayını
- Mobil uygulamada Android tarafında yerel offline kuyruğun tam kalıcılık testi
- TCMB canlı kur verisinin canlı sunucuda doğrulanması
- GİB/entegratör tarafından UBL-TR XML'in doğrulanması
- Gerçek ücretsiz LLM API entegrasyonu
- Gerçek GA4/Meta Pixel kimlikleri ve demo dönüşüm event'lerinin canlı ölçümü
- GitHub Actions/CI-CD kurulumu
- Kapsamlı uçtan uca test ve yük testleri

### Pazarlama — başlık durumu

Tamamlanan çıktılar:

- Ürün adı: YapıRota
- Rakip analizi ve konumlandırma
- SEO odaklı tanıtım sitesi
- Anahtar kelime odaklı yapılandırılmış veri
- Fiyat tablosu
- Demo talep formu
- Google Ads anahtar kelime, negatif kelime ve bütçe kurgusu
- Meta ve LinkedIn hedef kitle/bütçe kurguları
- 30 günlük içerik takvimi
- 5 sosyal medya tasarımı
- LinkedIn carousel
- 30 saniyelik demo videosu
- Tek sayfalık PDF broşür
- Demo davet e-postası
- İlk 3 ay demo, dönüşüm ve CAC hedefleri
- GA4/Meta kurulum talimatları

Bitmeyen veya çevre bilgisi gerektirenler:

- Gerçek GA4/Meta Pixel hesap kimlikleri
- Gerçek reklam kampanyaları ve harcama
- Canlı demo dönüşüm event'leri
- Gerçek müşteri referansı/ROI kanıtı
- Gerçek hosting alanında demo/video yayınlaması

### Teslim dosyaları

- Android APK: `pazarlama/YapiRota-Saha.apk`
- PDF broşür: `pazarlama/YapiRota-Brosur.pdf`
- LinkedIn carousel PDF: `pazarlama/YapiRota-LinkedIn-Carousel.pdf`
- Demo videosu: `pazarlama/YapiRota-Demo-30sn.mp4`
- İçerik takvimi: `pazarlama/30-gun-icerik.csv`
- Kurulum ve mimari açıklaması: `README.md`
- Detaylı durum raporu: `TESLIM_RAPORU.md`

Saygılarımızla,
