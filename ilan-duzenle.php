<?php
/**
 * İlan Düzenleme Sayfası
 * Kullanıcının kendi kitap ilanının bilgilerini ve fotoğrafını güncellemesini sağlar.
 */
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';      // Veritabanı bağlantısı
require_once __DIR__ . '/includes/auth.php';  // Oturum ve yardımcı fonksiyonlar

// 1. Oturum kontrolü
girisGerekli('İlan düzenlemek için önce giriş yapmalısınız.');

// 2. İlan ID doğrulaması (GET veya POST)
$ilanId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$ilanId && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $ilanId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
}

// Geçersiz, sıfır veya negatif ID kabul edilmez
if (!$ilanId || $ilanId <= 0) {
    kayitBulunamadiGoster($pdo, 'Düzenlemek istediğiniz ilan numarası geçersiz.');
}

// 3. Yetki kontrolü (IDOR koruması)
// İlan veritabanından çekilir ve sahibinin giriş yapan kullanıcı olup olmadığına bakılır.
$stmt = $pdo->prepare('SELECT * FROM ilanlar WHERE id = ? LIMIT 1');
$stmt->execute([$ilanId]);
$ilan = $stmt->fetch();

// İlan yoksa "bulunamadı" sayfası gösterilir
if (!$ilan) {
    kayitBulunamadiGoster($pdo);
}

// İlan başkasına aitse erişim engellenir
if ((int) $ilan['kullanici_id'] !== (int) $_SESSION['kullanici_id']) {
    yetkisizErisimGoster(
        $pdo,
        'Bu ilanı düzenleme veya silme yetkiniz yok. Yalnızca kendi ilanınız üzerinde işlem yapabilirsiniz.'
    );
}

// 4. Form alanları mevcut ilan bilgileriyle doldurulur
$hatalar = [];
$kitapAdi     = (string) $ilan['kitap_adi'];
$yazar        = (string) $ilan['yazar'];
$durum        = (string) $ilan['durum'];
$takasTercihi = (string) $ilan['takas_tercihi'];
$aciklama     = (string) $ilan['aciklama'];
$mevcutFoto   = (string) $ilan['fotograf_yolu'];

// 5. Form gönderildiyse işlenir
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfDogrula()) {
        $hatalar[] = 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen sayfayı yenileyip tekrar deneyin.';
    } else {
        // Gelen değerlerin başındaki ve sonundaki boşluklar temizlenir
        $kitapAdi     = trim((string) ($_POST['kitap_adi'] ?? ''));
        $yazar        = trim((string) ($_POST['yazar'] ?? ''));
        $durum        = trim((string) ($_POST['durum'] ?? ''));
        $takasTercihi = trim((string) ($_POST['takas_tercihi'] ?? ''));
        $aciklama     = trim((string) ($_POST['aciklama'] ?? ''));

        // Takas tercihi boşsa varsayılan değer atanır
        if ($takasTercihi === '') {
            $takasTercihi = 'Herhangi';
        }

        // 6. Sunucu tarafı doğrulama
        if (mb_strlen($kitapAdi) < 2 || mb_strlen($kitapAdi) > 180) {
            $hatalar[] = 'Kitap adı 2 ile 180 karakter arasında olmalıdır.';
        }

        if (mb_strlen($yazar) < 2 || mb_strlen($yazar) > 140) {
            $hatalar[] = 'Yazar adı 2 ile 140 karakter arasında olmalıdır.';
        }

        // Durum yalnızca izin verilen seçeneklerden biri olabilir
        if (!in_array($durum, GECERLI_KITAP_DURUMLARI, true)) {
            $hatalar[] = 'Lütfen geçerli bir kitap durumu seçin.';
        }

        if (mb_strlen($takasTercihi) > 150) {
            $hatalar[] = 'Takas tercihi en fazla 150 karakter olabilir.';
        }

        if (mb_strlen($aciklama) < 10 || mb_strlen($aciklama) > 2000) {
            $hatalar[] = 'Açıklama alanı en az 10, en fazla 2000 karakter olmalıdır.';
        }

        // 7. Fotoğraf yükleme (yeni dosya seçilmezse eskisi korunur)
        $yeniFotoYolu = $mevcutFoto;
        $fotoDegisti = false;

        if ($hatalar === [] && isset($_FILES['fotograf']) && ($_FILES['fotograf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $yuklemeSonucu = kitapFotografiYukle($_FILES['fotograf'], false);
            if (!$yuklemeSonucu['basarili']) {
                $hatalar[] = (string) $yuklemeSonucu['hata'];
            } elseif ($yuklemeSonucu['yol'] !== null) {
                $yeniFotoYolu = (string) $yuklemeSonucu['yol'];
                $fotoDegisti = true;
            }
        }

        // 8. Hata yoksa ilan güncellenir
        if ($hatalar === []) {
            // Ek savunma katmanı: WHERE koşulunda kullanici_id de doğrulanır
            $guncelle = $pdo->prepare(
                'UPDATE ilanlar
                 SET kitap_adi = ?, yazar = ?, durum = ?, takas_tercihi = ?, aciklama = ?, fotograf_yolu = ?
                 WHERE id = ? AND kullanici_id = ?'
            );
            $guncelle->execute([
                $kitapAdi,
                $yazar,
                $durum,
                $takasTercihi,
                $aciklama,
                $yeniFotoYolu,
                $ilanId,
                (int) $_SESSION['kullanici_id'],
            ]);

            // Eski fotoğraf, güncelleme yapıldıktan sonra silinir
            if ($fotoDegisti) {
                eskiFotografiSil($mevcutFoto);
            }

            // 9. Başarı mesajı ve ilan detayına yönlendirme
            flashAyarla('basari', 'İlan bilgileriniz başarıyla güncellendi.');
            header('Location: ilan-detay.php?id=' . $ilanId);
            exit;
        }
    }
}

// 10. Sayfa başlığı ve ortak üst kısım
$sayfaBasligi = 'İlanı Düzenle';
require __DIR__ . '/includes/header.php';
?>

<section class="container page-section">
    <?php // Sayfa yolu (breadcrumb) ?>
    <nav class="breadcrumb" aria-label="Sayfa yolu">
        <a href="panelim.php">Hesabım</a>
        <span aria-hidden="true">/</span>
        <a href="ilan-detay.php?id=<?= (int) $ilanId ?>"><?= e($ilan['kitap_adi']) ?></a>
        <span aria-hidden="true">/</span>
        <span>Düzenle</span>
    </nav>

    <div class="form-card form-card-wide">
        <div class="form-header">
            <h1>İlanı Düzenle</h1>
            <p>Kitap bilgilerini veya fotoğrafını güncelleyebilirsiniz.</p>
        </div>

        <?php // Hata mesajları (e() ile XSS'e karşı kaçışlanır) ?>
        <?php if ($hatalar !== []): ?>
            <div class="alert alert-hata" role="alert">
                <ul class="error-list">
                    <?php foreach ($hatalar as $hata): ?>
                        <li><?= e($hata) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php // Dosya yükleyebilmek için enctype="multipart/form-data" gereklidir ?>
        <form method="post" action="ilan-duzenle.php?id=<?= (int) $ilanId ?>" enctype="multipart/form-data" novalidate>
            <?= csrfAlani() ?>
            <input type="hidden" name="id" value="<?= (int) $ilanId ?>">

            <?php // Kitap adı ve yazar ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="kitap_adi">Kitap Adı</label>
                    <input
                        type="text"
                        id="kitap_adi"
                        name="kitap_adi"
                        value="<?= e($kitapAdi) ?>"
                        required
                        maxlength="180"
                    >
                </div>

                <div class="form-group">
                    <label for="yazar">Yazar</label>
                    <input
                        type="text"
                        id="yazar"
                        name="yazar"
                        value="<?= e($yazar) ?>"
                        required
                        maxlength="140"
                    >
                </div>
            </div>

            <?php // Kitap durumu ve takas tercihi ?>
            <div class="form-row">
                <div class="form-group">
                    <label for="durum">Kitabın Durumu</label>
                    <select id="durum" name="durum" required>
                        <?php foreach (GECERLI_KITAP_DURUMLARI as $secenek): ?>
                            <option value="<?= e($secenek) ?>" <?= $durum === $secenek ? 'selected' : '' ?>>
                                <?= e($secenek) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="takas_tercihi">Takas Tercihi</label>
                    <input
                        type="text"
                        id="takas_tercihi"
                        name="takas_tercihi"
                        value="<?= e($takasTercihi) ?>"
                        maxlength="150"
                    >
                    <span class="form-hint">Boş bırakırsanız “Herhangi” olarak kaydedilir.</span>
                </div>
            </div>

            <?php // Açıklama alanı ?>
            <div class="form-group">
                <label for="aciklama">Açıklama ve Teslimat Notu</label>
                <textarea
                    id="aciklama"
                    name="aciklama"
                    required
                    maxlength="2000"
                ><?= e($aciklama) ?></textarea>
            </div>

            <?php // Mevcut fotoğraf önizlemesi ve yeni dosya seçimi ?>
            <div class="form-group">
                <label for="fotograf">Kitap Fotoğrafı (Değiştirmek isterseniz seçin)</label>
                <div class="upload-box">
                    <div id="fotograf-onizleme" class="upload-preview">
                        <img src="<?= e($mevcutFoto) ?>" alt="Mevcut kitap fotoğrafı">
                    </div>
                    <div>
                        <input
                            type="file"
                            id="fotograf"
                            name="fotograf"
                            accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                        >
                        <span class="form-hint">Yeni dosya seçmezseniz mevcut fotoğraf korunur. (JPG/PNG/WEBP, maks. 3 MB)</span>
                        <span id="fotograf-hata" class="form-hint" style="color: #99321C; font-weight: 600;"></span>
                    </div>
                </div>
            </div>

            <?php // Kaydet ve iptal butonları ?>
            <div style="display:flex; flex-wrap:wrap; gap:12px; margin-top:24px;">
                <button type="submit" class="btn btn-primary btn-lg">Değişiklikleri Kaydet</button>
                <a href="ilan-detay.php?id=<?= (int) $ilanId ?>" class="btn btn-ghost btn-lg">İptal Et</a>
            </div>
        </form>
    </div>
</section>

<?php // Ortak alt kısım ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
