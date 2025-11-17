// assets/js/live_search.js

document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('liveSearchInput');
    const resultsDropdown = document.getElementById('searchResultsDropdown');

    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const query = this.value.trim();

            if (query.length > 1) {
                // Panggil file PHP kita menggunakan Fetch API
                fetch(`live_search.php?query=${encodeURIComponent(query)}`)
                    .then(response => response.json())
                    .then(data => {
                        // Bersihkan hasil sebelumnya
                        resultsDropdown.innerHTML = '';

                        if (data.length > 0) {
                            // Jika ada hasil, bangun daftar tautan
                            data.forEach(item => {
                                const link = document.createElement('a');
                                link.href = `detail_produk.php?product_id=${item.id}`;
                                link.className = 'dropdown-item d-flex align-items-center';
                                link.innerHTML = `
                                    <img src="${item.image}" alt="" class="me-2" style="width: 40px; height: 40px; object-fit: cover; border-radius: 4px;">
                                    <span>${item.name}</span>
                                `;
                                resultsDropdown.appendChild(link);
                            });
                            resultsDropdown.style.display = 'block'; // Tampilkan dropdown
                        } else {
                            // Jika tidak ada hasil, sembunyikan dropdown
                            resultsDropdown.style.display = 'none';
                        }
                    })
                    .catch(error => {
                        console.error('Error fetching search results:', error);
                        resultsDropdown.style.display = 'none';
                    });
            } else {
                // Jika input kosong, sembunyikan dropdown
                resultsDropdown.style.display = 'none';
            }
        });

        // Sembunyikan dropdown jika mengklik di luar area pencarian
        document.addEventListener('click', function(event) {
            const searchContainer = document.querySelector('.search-container');
            if (!searchContainer.contains(event.target)) {
                resultsDropdown.style.display = 'none';
            }
        });
    }
});