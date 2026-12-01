# Android APK Teslim

Kurulum: PWA şu anda installable Android uygulaması olarak açılabilir.

Üretim APK için:
1. Android Studio ve JDK 17 kur.
2. Bubblewrap TWA paketini kur.
3. `npx @bubblewrap/cli init --manifest=https://CANLI-ALAN/manifest.webmanifest`
4. App name: YapıRota Saha
5. Package: tr.demirtas.yapirota
6. HTTPS siteyi Digital Asset Links ile doğrula.
7. `bubblewrap build` ile APK/AAB oluştur.

Bu teslimde HTTPS canlı alanı olmadığı için imzalı APK dosyası üretilemedi; PWA kaynak kodu ve TWA yapılandırma talimatı tamamlandı.
