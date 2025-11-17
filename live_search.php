<?php
require_once 'db_connect.php';
$conn = connect_db();

// 1. Ambil kata kunci dari parameter URL (?query=...)
$query = isset($_GET['query']) ? trim($_GET['query']) : '';
$results = [];

// 2. Hanya jalankan pencarian jika ada kata kunci (minimal 2 huruf)
if (strlen($query) > 1) {
    // 3. Gunakan LIKE dengan wildcard (%) untuk mencari kemiripan
    $search_term = "%" . $query . "%";
    
    // 4. Siapkan query yang aman dengan prepared statement
    $stmt = $conn->prepare(
        "SELECT product_id, name, foto_produk 
         FROM produk 
         WHERE name LIKE ? AND is_available = 1 
         LIMIT 6" // Batasi hasil agar tidak terlalu banyak
    );
    $stmt->bind_param("s", $search_term);
    $stmt->execute();
    $result = $stmt->get_result();

    // 5. Masukkan hasil ke dalam array
    while ($row = $result->fetch_assoc()) {
        $results[] = [
            'id' => $row['product_id'],
            'name' => htmlspecialchars($row['name']),
            // Gunakan BASE_URL untuk path gambar yang benar
            'image' => BASE_URL . htmlspecialchars($row['foto_produk'] ?? 'assets/img/placeholder.jpg') 
        ];
    }
    $stmt->close();
}

$conn->close();

// 6. Set header sebagai JSON dan kembalikan hasilnya dalam format JSON
header('Content-Type: application/json');
echo json_encode($results);
?>