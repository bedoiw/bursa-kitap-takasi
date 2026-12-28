<?php
declare(strict_types=1);

/**
 * Dosya: ilan-sil.php
 * Amaç: Kullanıcının kendi kitap ilanını güvenli bir şekilde (oturum, IDOR ve CSRF kontrolleriyle) silmesini sağlar.
 * Not: GET isteğiyle onay ekranı gösterilir, kalıcı silme yalnızca POST isteğiyle gerçekleştirilir.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// 1. Oturum kontrolü
girisGerekli('İlan silmek için önce giriş yapmalısınız.');

// 2. İlan ID doğrulaması (POST veya GET)
$ilanId = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$ilanId) {
    $ilanId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
}

// ID geçersizse veya 0'dan küçükse hata sayfasını gösterir.
if (!$ilanId || $ilanId <= 0) {
    kayitBulunamadiGoster($pdo, 'Silmek istediğiniz ilan numarası geçersiz.');
}

// 3. KRİTİK YETKİLENDİRME KONTROLÜ (IDOR Koruması):
// Dosyanın en başında veritabanından ilanın kullanici_id değeri çekilir
// ve $_SESSION['kullanici_id'] ile karşılaştırılır.
$stmt = $pdo->prepare('SELECT id, kullanici_id, kitap_adi, yazar, fotograf_yolu FROM ilanlar WHERE id = ? LIMIT 1');
$stmt->execute([$ilanId]);
$ilan = $stmt->fetch();

// Veritabanında bu ID'ye ait ilan bulunamazsa hata döndürür.
if (!$ilan) 
{
    kayitBulunamadiGoster($pdo);
}

// İlanı silmeye çalışan kişi ilanın sahibi değilse işlemi engeller.
if ((int) $ilan['kullanici_id'] !== (int) $_SESSION['kullanici_id']) {
    yetkisizErisimGoster(
        $pdo,
        'Bu ilanı düzenleme veya silme yetkiniz yok. Yalnızca kendi ilanınız üzerinde işlem yapabilirsiniz.'
    );
}

// 4. POST ile kalıcı silme işlemi (CSRF doğrulamalı)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Formun dış kaynaklı olmadığını doğrulayarak CSRF saldırılarını önler.
    if (!csrfDogrula()) {
        flashAyarla('hata', 'Güvenlik doğrulaması (CSRF) başarısız oldu. Lütfen tekrar deneyin.');
        header('Location: ilan-detay.php?id=' . $ilanId);
        exit;
    }

    // Ek savunma katmanı: WHERE koşulunda kullanici_id de doğrulanır
    $silStmt = $pdo->prepare('DELETE FROM ilanlar WHERE id = ? AND kullanici_id = ?');
    $silStmt->execute([$ilanId, (int) $_SESSION['kullanici_id']]);

    // Kayıt başarıyla silindiyse sunucudaki fotoğraf dosyasını da temizler.
    if ($silStmt->rowCount() > 0) {
        eskiFotografiSil((string) $ilan['fotograf_yolu']);
        flashAyarla('basari', '“' . $ilan['kitap_adi'] . '” ilanı kalıcı olarak silindi.');
    }

    // İşlem sonrası kullanıcıyı kendi ilanları sekmesine yönlendirir.
    header('Location: panelim.php?sekme=ilanlarim');
    exit;
}

// 5. İlan sahibi GET ile ilan-sil.php?id=... adresine geldiyse güvenli onay ekranı göster
$sayfaBasligi = 'İlanı Sil';
require __DIR__ . '/includes/header.php';
?>

<!-- İlan Silme Onay Kartı -->
<section class="container state-page">
    <div class="state-card state-card-danger">
        <span class="state-code">SİLME ONAYI</span>
        <h1>Bu ilanı silmek istediğinize emin misiniz?</h1>
        <p class="state-message">
            <strong><?= e($ilan['kitap_adi']) ?></strong> (<?= e($ilan['yazar']) ?>) ilanı ve bu ilana gelen tüm takas istekleri kalıcı olarak silinecektir. Bu işlem geri alınamaz.
        </p>
        <div class="state-actions">
            <form method="post" action="ilan-sil.php" class="inline-form">
                <?= csrfAlani() ?>
                <input type="hidden" name="id" value="<?= (int) $ilan['id'] ?>">
                <button type="submit" class="btn btn-danger">Evet, İlanı Kalıcı Olarak Sil</button>
            </form>
            <a href="ilan-detay.php?id=<?= (int) $ilan['id'] ?>" class="btn btn-outline">Vazgeç</a>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
