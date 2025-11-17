<?php
session_start();
require_once 'db_connect.php'; // Pastikan ini mengarah ke file koneksi database Anda
$conn = connect_db(); // Fungsi untuk mendapatkan koneksi mysqli

// Logika untuk header (jumlah item keranjang, status login)
$cart_page_url = 'gallery_page.php?from_checkout=empty_cart&source=gallery_header';
$cart_item_count = 0;
$is_any_user_logged_in = isset($_SESSION['user']);
$current_fullname = $_SESSION['user']['nama_lengkap'] ?? '';
$current_username = $_SESSION['user']['username'] ?? '';
$current_email = $_SESSION['user']['email'] ?? '';
$login_url = "login.php";
$register_url = "register.php";
$logout_url = "logout.php";

// contact
$index_contact_error = $_SESSION['index_contact_error'] ?? '';
unset($_SESSION['index_contact_error']);

$index_contact_success = $_SESSION['index_contact_success'] ?? '';
unset($_SESSION['index_contact_success']);

$form_data_idx = $_SESSION['form_data_index_contact'] ?? [];
unset($_SESSION['form_data_index_contact']);

// Ambil semua kategori dari database untuk ditampilkan sebagai filter
$sql_kategori = "SELECT kategori_id, nama_kategori FROM kategoriproduk ORDER BY nama_kategori ASC";
$result_kategori = $conn->query($sql_kategori);
$kategori_list = [];
if ($result_kategori->num_rows > 0) {
    while($row_kat = $result_kategori->fetch_assoc()) {
        $kategori_list[] = $row_kat;
    }
}
// 2. Tentukan Kategori yang Sedang Aktif
$kategori_filter_id = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;

// 3. Query untuk Mengambil Produk
$sql_produk = "SELECT p.product_id, p.name AS nama_produk, p.harga, p.foto_produk, p.stok, k.nama_kategori
                FROM produk p
                LEFT JOIN kategoriproduk k ON p.kategori_id = k.kategori_id
                WHERE p.is_available = 1";

// Jika ada filter kategori, tambahkan kondisi WHERE
if ($kategori_filter_id > 0) {
    $sql_produk .= " AND p.kategori_id = ?";
}

$sql_produk .= " ORDER BY p.name ASC";
$stmt_produk = $conn->prepare($sql_produk);

if ($kategori_filter_id > 0) {
    $stmt_produk->bind_param("i", $kategori_filter_id);
}

$stmt_produk->execute();
$result_produk = $stmt_produk->get_result();

if ($is_any_user_logged_in && isset($_SESSION['user']['user_id'])) {
    $user_id_session = $_SESSION['user']['user_id'];
    $stmt_cart_count = $conn->prepare("SELECT SUM(kuantitas) as total_items FROM cart WHERE user_id = ?");
    if ($stmt_cart_count) {
        $stmt_cart_count->bind_param("i", $user_id_session);
        $stmt_cart_count->execute();
        $result_cart_count = $stmt_cart_count->get_result();
        if ($row_count = $result_cart_count->fetch_assoc()) {
            $cart_item_count = (int)($row_count['total_items'] ?? 0);
        }
        $stmt_cart_count->close();
    }
}
if ($cart_item_count > 0) {
    $cart_page_url = 'checkout.php';
}

// untuk pesan singkat
$index_contact_error = $_SESSION['index_contact_error'] ?? ''; unset($_SESSION['index_contact_error']);
$index_contact_success = $_SESSION['index_contact_success'] ?? ''; unset($_SESSION['index_contact_success']);
$form_data_idx = $_SESSION['form_data_index_contact'] ?? []; unset($_SESSION['form_data_index_contact']);
$default_email_idx = $current_email;

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Galeri Produk - Bloomarie</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montagu+Slab:opsz,wght@16..144,100..700&family=Inter:wght@300;400;500;600&family=Cooper+Black&family=Luxurious+Script&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css"> 
</head>
<body class="gallery-page-body">

    <div id="page-wrapper">
        
        <?php include 'includes/header.php'; ?>
        
        <section class="gallery-header-section text-center py-5" style="background-color: var(--accent-soft-pink);">
            <div class="container">
                <h1 class="bloomarie-title gallery-main-title-text">Gallery</h1>
                <p class="gallery-subtitle-text lead" style="color: var(--text-medium); font-family: var(--secondary-font);">
                    Find the perfect bouquet for every special moment.
                </p>
            </div>
            <?php include 'includes/flash_message.php'; ?>
        </section>

        <section class="gallery-content-section py-5">
            <div class="container">
                <div class="category-filter-nav text-center mb-5">
                    <a href="gallery_page.php" class="btn btn-outline-secondary <?php if ($kategori_filter_id == 0) echo 'active'; ?>">All products</a>
                    <?php foreach ($kategori_list as $kategori): ?>
                        <a href="gallery_page.php?kategori_id=<?php echo $kategori['kategori_id']; ?>" 
                        class="btn btn-outline-secondary <?php if ($kategori_filter_id == $kategori['kategori_id']) echo 'active'; ?>">
                            <?php echo htmlspecialchars($kategori['nama_kategori']); ?>
                        </a>
                    <?php endforeach; ?>
                </div>
                <?php if (isset($_GET['item_added'])): ?>
                    <div class="alert alert-success text-center" role="alert">
                        "<?php echo sanitize_output(urldecode($_GET['item_added'])); ?>"  was successfully added to your cart!
                    <?php endif; ?>
                    <?php if (isset($_GET['error'])): ?>
                    <div class="alert alert-danger text-center" role="alert">
                        <?php
                        if ($_GET['error'] == 'insufficient_stock') {
                            // Sanitize the product name from the URL to prevent XSS attacks
                            $productName = isset($_GET['product_name']) ? htmlspecialchars($_GET['product_name'], ENT_QUOTES, 'UTF-8') : 'the product';

                            // Display the message in English
                            echo "Sorry, there is not enough stock for <strong>" . $productName . "</strong> to fulfill your request.";
                        }
                        // You can add other error cases here. For example:
                        elseif ($_GET['error'] == 'invalid_input') {
                            echo "The quantity provided is invalid. Please enter a valid number.";
                        }
                        ?>
                    </div>
                <?php endif; ?>
                
                <div class="row mt-4 justify-content-center g-4">
                    <?php
                    // Cek apakah ada filter kategori dari URL
                    $kategori_filter_id = isset($_GET['kategori_id']) ? (int)$_GET['kategori_id'] : 0;
                    
                    $sql_produk = "SELECT p.product_id, p.name AS nama_produk, p.harga, p.foto_produk, p.deskripsi, p.stok, k.nama_kategori
                                    FROM produk p
                                    LEFT JOIN kategoriproduk k ON p.kategori_id = k.kategori_id
                                    WHERE p.is_available = 1";

                    // Jika ada filter ID kategori, tambahkan ke query
                    if ($kategori_filter_id > 0) {
                        $sql_produk .= " AND p.kategori_id = " . $kategori_filter_id;
                    }

                    $sql_produk .= " ORDER BY p.name ASC";
                    $result_produk = $conn->query($sql_produk);
                    
                    if ($result_produk && $result_produk->num_rows > 0) {
                        while ($product = $result_produk->fetch_assoc()) :
                            $bg_class = 'default-bg';
                            $kategori_slug = strtolower(str_replace(' ', '', $product['nama_kategori'] ?? 'default'));
                            if (in_array($kategori_slug.'-bg', ['rose-bg', 'hydrangea-bg', 'mixflowers-bg', 'tulip-bg', 'orchid-bg'])) {
                                $bg_class = $kategori_slug . '-bg';
                            }
                    ?>
                            <div class="col-sm-6 col-md-4 col-lg-4 d-flex align-items-stretch">
                                <a href="detail_produk.php?product_id=<?php echo $product['product_id']; ?>" class="product-card-link">
                                    <div class="product-card w-100">
                                        <img src="<?php echo sanitize_output(!empty($product['foto_produk']) ? $product['foto_produk'] : 'https://placehold.co/453x454/E0D8D1/7D6E63?text=Bloomarie'); ?>"
                                        alt="<?php echo sanitize_output($product['nama_produk']); ?>" class="product-image">
                                        <div class="product-info <?php echo $bg_class; ?>">
                                            <h3 class="product-name"><?php echo sanitize_output($product['nama_produk']); ?></h3>
                                            <p class="product-price" ...>
                                                Rp <?php echo number_format($product['harga'], 0, ',', '.'); ?>
                                            </p>
                                            <small class="mb-2 d-block" ...>Stock: <?php echo $product['stok']; ?></small>

                                            <span class="btn btn-sm btn-submit-passive">
                                                View Details
                                            </span>
                                        </div>
                                    </div>
                                </a>
                            </div>
                            <?php
                        endwhile;
                    } else {
                        echo "<div class='col-12 text-center py-5'><p class='text-muted fst-italic'>There are no products available in the gallery at this time.</p></div>";
                    }
                    $conn->close();
                    ?>
                </div>
                <div class="row mt-5 pt-4">
                    <div class="col-12">
                        <div class="custom-order-banner">
                            <div class="icon-wrapper mb-3">
                                <i class="fas fa-paint-brush fa-3x"></i>
                            </div>
                            <h3 class="fw-bolder">Dreaming of a Custom Bouquet?</h3>
                            <p class="lead" style="font-size: 1.1rem; max-width: 600px; margin-left: auto; margin-right: auto;">
                                Don't hesitate to bring your dream bouquet to life. Our team here to craft a unique arrangement, just for you.
                            </p>
                            <a href="kostum_order.php" class="btn btn-dark btn-lg mt-3">
                                <i class="fas fa-cut me-2"></i>Create a Custom Order Now
                            </a>
                        </div>
                    </div>
                </div>

                <div class="mt-5 text-center">
                    <a href="index.php" class="btn btn-outline-secondary me-2"><i class="fas fa-arrow-left me-2"></i> Return to Homepage</a>
                </div>
            </div>
        </section>
        
        <?php include 'includes/footer.php'; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="assets/js/custom.js"></script>
    <!-- <script>
        document.addEventListener('DOMContentLoaded', function() {
    const contactModalEl = document.getElementById('contactModal');
    if (contactModalEl) {
        const contactModalForm = document.getElementById('contactModalForm');
        const contactModalAlerts = document.getElementById('contactModalAlerts');
        if (contactModalForm) {
            contactModalForm.addEventListener('submit', function(event) {
                event.preventDefault();
                contactModalAlerts.innerHTML = '';
                const formData = new FormData(contactModalForm);
                const submitButton = contactModalForm.querySelector('button[type="submit"]');
                const originalButtonText = submitButton.innerHTML;
                submitButton.disabled = true;
                submitButton.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Mengirim...';
                
                    fetch('proses_kontak.php', { method: 'POST', body: formData, headers: { 'X-Requested-With': 'XMLHttpRequest' }})
                    .then(response => response.json())
                    .then(data => {
                        if (data.status === 'success') {
                            contactModalAlerts.innerHTML = `<div class="alert alert-success">${data.message}</div>`;
                            contactModalForm.reset();
                            // Reset field yang sudah terisi otomatis jika user login
                            <?php if ($is_user_logged_in_header): ?>
                                document.getElementById('modal_nama_pengirim').value = "<?php echo htmlspecialchars(addslashes($current_fullname_header ?: $current_username_header)); ?>";
                                document.getElementById('modal_email_pengirim').value = "<?php echo htmlspecialchars(addslashes($current_email_header)); ?>";
                            <?php endif; ?>
                            setTimeout(() => { 
                                const modal = bootstrap.Modal.getInstance(contactModalEl);
                                if (modal) {
                                    modal.hide();
                                }
                                contactModalAlerts.innerHTML = ''; 
                            }, 3000);
                        } else {
                            let errMsg = data.message || 'Terjadi kesalahan.';
                            if (data.errors) {
                                errMsg += '<ul>';
                                for (const field in data.errors) { errMsg += `<li>${data.errors[field]}</li>`; }
                                errMsg += '</ul>';
                            }
                            contactModalAlerts.innerHTML = `<div class="alert alert-danger">${errMsg}</div>`;
                        }
                    })
                    .catch(error => {
                        contactModalAlerts.innerHTML = `<div class="alert alert-danger">Tidak dapat terhubung ke server.</div>`;
                    })
                    .finally(() => {
                        submitButton.disabled = false;
                        submitButton.innerHTML = originalButtonText;
                    });
                });
            }
        }
    });
    </script> -->
</body>
</html>