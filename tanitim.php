<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/auth.php';
?>
<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>YapıRota | Yapı Market ve Hırdavat Yönetim Sistemi</title>

    <meta name="description" content="YapıRota ile yapı market ve hırdavat işletmenizin stok, cari, depo, sipariş ve tahsilat süreçlerini tek sistemden yönetin. Demo talep edin.">

    <meta name="keywords" content="yapı market programı, nalbur programı, hırdavat programı, stok takip programı, cari takip programı, yapı market ERP">

    <meta name="robots" content="index, follow">
    <meta name="author" content="YapıRota">

    <meta property="og:title" content="YapıRota | İşletmenizin kontrolü tek yerde">
    <meta property="og:description" content="Yapı market ve hırdavat işletmeleri için yönetim çözümü.">
    <meta property="og:type" content="website">

    <!-- Google Analytics 4 and Meta Pixel: yalnızca gerçek ölçüm kimliği/varlık ID'si alındığında etkinleştirin. -->

    <script type="application/ld+json">
        {
            "@context": "https://schema.org",
            "@type": "SoftwareApplication",
            "name": "YapıRota",
            "applicationCategory": "BusinessApplication",
            "operatingSystem": "Web",
            "description": "Yapı market ve hırdavat işletmeleri için stok, cari, depo ve satış yönetim sistemi."
        }
    </script>

    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: Arial, sans-serif;
            color: #1e293b;
            background: #f8fafc;
            line-height: 1.6;
        }

        header {
            background: #fff;
            padding: 20px 8%;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-bottom: 1px solid #e2e8f0;
        }

        .logo {
            font-size: 25px;
            font-weight: bold;
            color: #163b65;
        }

        nav a {
            margin-left: 24px;
            text-decoration: none;
            color: #334155;
        }

        .hero {
            background: linear-gradient(120deg, #102f50, #23618a);
            color: white;
            padding: 90px 8%;
        }

        .hero h1 {
            font-size: 43px;
            max-width: 700px;
            line-height: 1.2;
        }

        .hero p {
            max-width: 620px;
            margin: 22px 0;
            font-size: 18px;
        }

        .btn {
            display: inline-block;
            background: #f4a62a;
            color: #172033;
            padding: 13px 25px;
            border-radius: 6px;
            text-decoration: none;
            font-weight: bold;
        }

        section {
            padding: 65px 8%;
        }

        .section-title {
            text-align: center;
            margin-bottom: 35px;
        }

        .features,
        .prices {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .item,
        .price {
            background: white;
            padding: 25px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .item h3,
        .price h3 {
            color: #163b65;
            margin-bottom: 10px;
        }

        .price strong {
            font-size: 25px;
            display: block;
            margin: 12px 0;
        }

        #demo {
            background: #eaf0f6;
        }

        form {
            max-width: 550px;
            margin: auto;
            background: white;
            padding: 28px;
            border-radius: 10px;
        }

        input,
        textarea {
            width: 100%;
            padding: 12px;
            margin: 8px 0 16px;
            border: 1px solid #cbd5e1;
            border-radius: 5px;
        }

        button {
            width: 100%;
            padding: 14px;
            border: 0;
            border-radius: 5px;
            background: #163b65;
            color: white;
            font-size: 16px;
            cursor: pointer;
        }

        footer {
            background: #102f50;
            color: white;
            text-align: center;
            padding: 25px;
        }

        @media(max-width: 650px) {
            header {
                flex-direction: column;
                gap: 12px;
            }

            nav a {
                margin: 0 7px;
                font-size: 14px;
            }

            .hero h1 {
                font-size: 32px;
            }
        }
    </style>
</head>

<body>

    <header>
        <div class="logo">YapıRota</div>
        <nav>
            <a href="#ozellikler">Özellikler</a>
            <a href="#fiyatlar">Paketler</a>
            <a href="#demo">Demo</a>
        </nav>
    </header>

    <main>
        <section class="hero">
            <h1>Yapı marketinizin tüm işleri, tek rotada.</h1>
            <p>
                Stok, cari hesap, depo, sipariş ve tahsilat süreçlerinizi
                tek bir yönetim sistemi üzerinden takip edin.
            </p>
            <a href="#demo" class="btn">Ücretsiz Demo Talep Et</a>
        </section>

        <section id="ozellikler">
            <div class="section-title">
                <h2>İşletmenizin kontrolü elinizde</h2>
                <p>Yapı market ve hırdavat işletmelerinin ihtiyaçları için tasarlanıyor.</p>
            </div>

            <div class="features">
                <div class="item">
                    <h3>Stok Yönetimi</h3>
                    <p>Ürünlerinizi, miktarlarını ve depo hareketlerini takip edin.</p>
                </div>
                <div class="item">
                    <h3>Cari Hesap Takibi</h3>
                    <p>Müşteri ve tedarikçi hesaplarını, borç ve alacakları izleyin.</p>
                </div>
                <div class="item">
                    <h3>Depo Yönetimi</h3>
                    <p>Birden fazla depodaki ürün hareketlerini yönetin.</p>
                </div>
                <div class="item">
                    <h3>Sipariş ve Satış</h3>
                    <p>Siparişten teslimat ve faturalandırma süreçlerine hazırlanın.</p>
                </div>
            </div>
        </section>

        <section id="fiyatlar">
            <div class="section-title">
                <h2>İşletmenize uygun paketler</h2>
                <p>Önerilen başlangıç fiyatları</p>
            </div>

            <div class="prices">
                <div class="price">
                    <h3>Başlangıç</h3>
                    <strong>990 TL / ay</strong>
                    <p>Küçük ölçekli işletmeler için.</p>
                </div>
                <div class="price">
                    <h3>Profesyonel</h3>
                    <strong>1.990 TL / ay</strong>
                    <p>Gelişmiş işletme yönetimi için.</p>
                </div>
                <div class="price">
                    <h3>Çok Depolu</h3>
                    <strong>2.990 TL / ay</strong>
                    <p>Birden fazla depo kullanan işletmeler için.</p>
                </div>
            </div>
            <p style="text-align:center;margin-top:20px;font-size:13px;">
                Fiyatlar proje kapsamında önerilen taslak fiyatlardır.
                Paket kapsamları ve ticari koşullar netleştirilecektir.
            </p>
        </section>

        <section id="demo">
            <div class="section-title">
                <h2>YapıRota'yı yakından tanıyın</h2>
                <p>Demo talebinizi bırakın, sizinle iletişime geçelim.</p>
            </div>

            <form action="demo-talep.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') ?>">
                <label>Ad Soyad</label>
                <input type="text" name="ad_soyad" required>

                <label>İşletme Adı</label>
                <input type="text" name="isletme" required>

                <label>Telefon</label>
                <input type="tel" name="telefon" required>

                <label>E-posta</label>
                <input type="email" name="email" required>

                <label>Mesajınız</label>
                <textarea name="mesaj" rows="4"></textarea>

                <button type="submit">Demo Talebi Gönder</button>
            </form>
        </section>
    </main>

    <footer>
        <p>© 2026 YapıRota | Yapı market ve hırdavat işletmeleri için yönetim çözümü.</p>
    </footer>

</body>

</html>