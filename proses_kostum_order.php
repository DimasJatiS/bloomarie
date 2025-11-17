<?php
session_start();
require_once 'db_connect.php';
$conn = connect_db();

// Pastikan pelanggan sudah login
if (!isCustomerLoggedIn()) {
    $_SESSION['kostum_order_error'] = "Anda harus login untuk mengirim permintaan pesanan khusus.";
    $_SESSION['redirect_url_after_login'] = 'kostum_order.php'; // Simpan halaman tujuan
    redirect('login.php');
    exit();
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $user_id = (int)$_SESSION['user']['user_id'];
    $deskripsi_request = trim($_POST['deskripsi_request'] ?? '');
    $budget_estimasi_str = trim($_POST['budget_estimasi'] ?? '');
    $existing_referensi_gambar_path = trim($_POST['existing_referensi_gambar_path'] ?? null);
    $referensi_gambar_final_path = $existing_referensi_gambar_path; // Default ke gambar yang sudah ada

    // Simpan data form awal ke session untuk pre-fill jika ada error
    $_SESSION['form_data_kostum_request'] = [
        'deskripsi_request' => $deskripsi_request,
        'budget_estimasi' => $budget_estimasi_str,
        'referensi_gambar_url' => $existing_referensi_gambar_path
    ];

    // Validasi
    if (empty($deskripsi_request)) {
        $_SESSION['kostum_order_error'] = "Deskripsi keinginan tidak boleh kosong.";
        redirect('kostum_order.php');
    }
    if (strlen($deskripsi_request) < 20) {
        $_SESSION['kostum_order_error'] = "Deskripsi keinginan terlalu singkat (minimal 20 karakter).";
        redirect('kostum_order.php');
    }

    $budget_estimasi_for_db = null;
    if (!empty($budget_estimasi_str)) {
        if (!is_numeric($budget_estimasi_str) || (float)$budget_estimasi_str < 0) {
            $_SESSION['kostum_order_error'] = "Estimasi budget harus berupa angka positif atau kosong.";
            redirect('kostum_order.php');
        }
        $budget_estimasi_for_db = (float)$budget_estimasi_str;
    }

    // --- Logika Upload File ---
    $upload_error_msg = '';
    $referensi_gambar_final_path = $existing_referensi_gambar_path; // Default ke path lama

    if (isset($_FILES['referensi_gambar_file']) && $_FILES['referensi_gambar_file']['error'] == UPLOAD_ERR_OK) {
        // Validasi file (ukuran, tipe) - tidak ada perubahan di sini
        $file_tmp_path = $_FILES['referensi_gambar_file']['tmp_name'];
        $file_name_original = basename($_FILES['referensi_gambar_file']['name']);
        $file_size = $_FILES['referensi_gambar_file']['size'];
        $file_ext = strtolower(pathinfo($file_name_original, PATHINFO_EXTENSION));

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $max_file_size = 4 * 1024 * 1024; // 4MB

        $image_info = @getimagesize($file_tmp_path);
        $mime_type = $image_info ? $image_info['mime'] : null;
        $allowed_mime_types = ['image/jpeg', 'image/png', 'image/gif'];

        if (!in_array($file_ext, $allowed_extensions) || !$image_info || !in_array($mime_type, $allowed_mime_types)) {
            $upload_error_msg = "Format file tidak diizinkan (JPG, JPEG, PNG, GIF).";
        } elseif ($file_size > $max_file_size) {
            $upload_error_msg = "Ukuran file terlalu besar (Maks 4MB).";
        } else {
            // =========================================================================
            // BAGIAN PALING PENTING ADA DI SINI: PENENTUAN PATH
            // =========================================================================

            // 1. Definisikan path absolut ke direktori root proyek.
            // dirname(__DIR__) akan menghasilkan path ke direktori di atas file saat ini (yaitu, root proyek 'uas').
            $project_root_path = rtrim($_SERVER['DOCUMENT_ROOT'], '/') . '/uas/';

            // 2. Tentukan subdirektori untuk upload.
            $upload_subdir = 'uploads/custom_orders/';

            // 3. Gabungkan menjadi path tujuan di server.
            $destination_directory = $project_root_path . $upload_subdir;

            // 4. Buat direktorinya jika belum ada.
            if (!is_dir($destination_directory)) {
                mkdir($destination_directory, 0777, true);
            }

            // 5. Buat nama file yang unik.
            $safe_original_name = preg_replace('/[^A-Za-z0-9_.-]/', '_', pathinfo($file_name_original, PATHINFO_FILENAME));
            if (empty($safe_original_name)) $safe_original_name = "ref_img";
            $new_file_name = 'customreq_' . $user_id . '_' . time() . '_' . $safe_original_name . '.' . $file_ext;
            
            // 6. Path lengkap tempat file akan disimpan di server.
            $target_file_path = $destination_directory . $new_file_name;

            // Pindahkan file yang di-upload ke lokasi tujuan
            if (move_uploaded_file($file_tmp_path, $target_file_path)) {
                // 7. Simpan HANYA path relatifnya ke database.
                $path_for_db = $upload_subdir . $new_file_name;
                $referensi_gambar_final_path = $path_for_db; // Update path final
                $_SESSION['form_data_kostum_request']['referensi_gambar_url'] = $referensi_gambar_final_path;
            } else {
                $upload_error_msg = "Gagal memindahkan file. Periksa izin folder upload di server.";
            }
        }
    } elseif (isset($_FILES['referensi_gambar_file']) && $_FILES['referensi_gambar_file']['error'] != UPLOAD_ERR_NO_FILE) {
        $upload_error_msg = "Kesalahan upload file (Kode: " . $_FILES['referensi_gambar_file']['error'] . ").";
    }

    if (!empty($upload_error_msg)) {
        $_SESSION['kostum_order_error'] = $upload_error_msg;
        redirect('kostum_order.php');
    }
    // --- Akhir Logika Upload File ---

    // Jika tidak ada file baru diupload & tidak ada file lama, path jadi NULL
    if (!isset($_FILES['referensi_gambar_file']) || $_FILES['referensi_gambar_file']['error'] == UPLOAD_ERR_NO_FILE) {
        if(empty($existing_referensi_gambar_path)) { // Jika dari awal memang tidak ada gambar
             $referensi_gambar_final_path = NULL;
        }
        // Jika ada existing_referensi_gambar_path dan tidak ada upload baru, $referensi_gambar_final_path sudah di-set ke existing.
    }


    $status_request = 'menunggu_konfirmasi_awal';

    $stmt = $conn->prepare("INSERT INTO orderkostum (user_id, deskripsi_request, budget_estimasi, referensi_gambar_url, status_request, tanggal_request) VALUES (?, ?, ?, ?, ?, NOW())");
    if ($stmt) {
        $stmt->bind_param("isdss", $user_id, $deskripsi_request, $budget_estimasi_for_db, $referensi_gambar_final_path, $status_request);
        if ($stmt->execute()) {
            $last_request_id = $conn->insert_id;
            unset($_SESSION['form_data_kostum_request']);
            
            // Set session untuk halaman sukses generik
            $_SESSION['last_order_type'] = 'kostum';
            $_SESSION['last_request_id'] = $last_request_id;
            
            // Hapus pesan sukses lama jika ada, akan digantikan oleh halaman order_success
            // unset($_SESSION['kostum_order_success']); 
            redirect('order_success.php'); // Arahkan ke halaman sukses yang sama
            exit();
        } else {
            error_log("MySQLi Execute Error (orderkostum): " . $stmt->error);
            $_SESSION['kostum_order_error'] = "Gagal menyimpan permintaan. Silakan coba lagi.";
            redirect('kostum_order.php');
        }
        $stmt->close();
    } else {
        error_log("MySQLi Prepare Error (orderkostum): " . $conn->error);
        $_SESSION['kostum_order_error'] = "Terjadi kesalahan pada server. Silakan coba lagi nanti.";
        redirect('kostum_order.php');
    }
    $conn->close();

} else {
    redirect('index.php');
}
?>
