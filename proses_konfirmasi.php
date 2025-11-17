<?php
session_start();
require_once 'db_connect.php';
$conn = connect_db();

// Hanya proses jika metode adalah POST dan pengguna sudah login
if (!isCustomerLoggedIn() || $_SERVER["REQUEST_METHOD"] != "POST") {
    redirect('login.php');
}

// Ambil semua data dari form
$order_id = isset($_POST['order_id']) ? (int)$_POST['order_id'] : null;
$request_id = isset($_POST['request_id']) ? (int)$_POST['request_id'] : null;
$bank_pengirim = trim($_POST['bank_pengirim'] ?? '');
$nama_rekening_pengirim = trim($_POST['nama_rekening_pengirim'] ?? '');
$jumlah_transfer = (float)($_POST['jumlah_transfer'] ?? 0);
$tanggal_transfer = trim($_POST['tanggal_transfer'] ?? '');
$user_id = (int)$_SESSION['user']['user_id'];

// Validasi Input Sederhana
$errors = [];
if (empty($bank_pengirim)) $errors[] = "Bank pengirim wajib diisi.";
if (empty($nama_rekening_pengirim)) $errors[] = "Nama pemilik rekening wajib diisi.";
if ($jumlah_transfer <= 0) $errors[] = "Jumlah transfer tidak valid.";
if (empty($tanggal_transfer)) $errors[] = "Tanggal transfer wajib diisi.";
if (!isset($_FILES['bukti_pembayaran']) || $_FILES['bukti_pembayaran']['error'] != UPLOAD_ERR_OK) {
    $errors[] = "Bukti pembayaran wajib diunggah.";
}

// Jika ada error, kembali ke halaman pembayaran dengan pesan
if (!empty($errors)) {
    $_SESSION['payment_error'] = implode('<br>', $errors);
    $_SESSION['form_data_payment'] = $_POST;
    $redirect_url = 'pembayaran.php?';
    if ($order_id) $redirect_url .= 'order_id=' . $order_id;
    if ($request_id) $redirect_url .= 'request_id=' . $request_id;
    redirect($redirect_url);
    exit();
}

// Proses Upload File Bukti Pembayaran
$target_dir = "uploads/bukti_pembayaran/";
if (!is_dir($target_dir)) {
    mkdir($target_dir, 0755, true);
}

$file_extension = strtolower(pathinfo($_FILES["bukti_pembayaran"]["name"], PATHINFO_EXTENSION));
$new_filename = uniqid('bukti_', true) . '.' . $file_extension;
$target_file = $target_dir . $new_filename;
$allowed_types = ['jpg', 'jpeg', 'png', 'pdf'];
$max_file_size = 3 * 1024 * 1024; // 3 MB

if (!in_array($file_extension, $allowed_types) || $_FILES["bukti_pembayaran"]["size"] > $max_file_size) {
    $_SESSION['payment_error'] = "File tidak valid. Pastikan formatnya JPG/PNG/PDF dan ukuran maks. 3MB.";
    $_SESSION['form_data_payment'] = $_POST;
    $redirect_url = 'pembayaran.php?';
    if ($order_id) $redirect_url .= 'order_id=' . $order_id;
    if ($request_id) $redirect_url .= 'request_id=' . $request_id;
    redirect($redirect_url);
    exit();
}

if (!move_uploaded_file($_FILES["bukti_pembayaran"]["tmp_name"], $target_file)) {
    $_SESSION['payment_error'] = "Gagal mengunggah file bukti pembayaran. Periksa izin folder.";
    $_SESSION['form_data_payment'] = $_POST;
    $redirect_url = 'pembayaran.php?';
    if ($order_id) $redirect_url .= 'order_id=' . $order_id;
    if ($request_id) $redirect_url .= 'request_id=' . $request_id;
    redirect($redirect_url);
    exit();
}

// Simpan ke Database (menggunakan transaksi untuk keamanan)
$conn->begin_transaction();
try {
    // 1. Simpan detail konfirmasi ke tabel `pembayaran` (BAGIAN INI SUDAH BENAR)
    $stmt_payment = $conn->prepare(
        "INSERT INTO pembayaran (order_id, kostum_request_id, bank_pengirim, nama_rekening_pengirim, jumlah_transfer, tanggal_transfer, bukti_pembayaran_url, tanggal_konfirmasi) 
         VALUES (?, ?, ?, ?, ?, ?, ?, NOW())"
    );
    $stmt_payment->bind_param("iisssds", $order_id, $request_id, $bank_pengirim, $nama_rekening_pengirim, $jumlah_transfer, $tanggal_transfer, $target_file);
    if (!$stmt_payment->execute()) {
        throw new Exception("Failed to save payment confirmation data.");
    }
    $stmt_payment->close();

    // 2. Update status pesanan menjadi 'menunggu_verifikasi'
    if ($order_id) {
        $stmt_update = $conn->prepare("UPDATE orders SET status = 'menunggu_verifikasi' WHERE order_id = ? AND user_id = ?");
        $stmt_update->bind_param("ii", $order_id, $user_id);
    } elseif ($request_id) {
        $stmt_update = $conn->prepare("UPDATE orderkostum SET status_request = 'menunggu_verifikasi' WHERE kostum_request_id = ? AND user_id = ?");
        $stmt_update->bind_param("ii", $request_id, $user_id);
    }
    
    // Eksekusi query update jika statement sudah disiapkan
    if (isset($stmt_update)) {
        if (!$stmt_update->execute()) {
            throw new Exception("Failed to update order status.");
        }
        $stmt_update->close();
    }

    // Jika semua berhasil, simpan semua perubahan
    $conn->commit();

    unset($_SESSION['form_data_payment']);
    $_SESSION['success_message'] = "Payment confirmation has been successfully sent. Our team will verify your payment soon.";
    redirect('riwayat_pesanan.php');

} catch (Exception $e) {
    // Jika terjadi error di mana pun dalam blok try, batalkan semua query
    $conn->rollback();
    // Hapus file yang sudah terlanjur di-upload
    if (file_exists($target_file)) {
        unlink($target_file);
    }
    // Set pesan error dan kembalikan ke halaman pembayaran
    $_SESSION['payment_error'] = "An error occurred in the system. Please try again. (" . $e->getMessage() . ")";
    $redirect_url = 'pembayaran.php?';
    if ($order_id) $redirect_url .= 'order_id=' . $order_id;
    if ($request_id) $redirect_url .= 'request_id=' . $request_id;
    redirect($redirect_url);
}

$conn->close();
?>