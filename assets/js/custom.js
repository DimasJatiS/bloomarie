
        // JavaScript Anda (search toggle, contact modal AJAX) tetap sama
        // ... (Salin semua JavaScript dari versi sebelumnya ke sini) ...
        document.addEventListener('DOMContentLoaded', function() {
            // Script untuk toggle search input
            const searchIconToggle = document.getElementById('searchIconToggle');
            const searchInput = document.getElementById('searchInput');
            const searchForm = document.getElementById('searchForm');
            let searchVisible = false;

            if(searchIconToggle && searchInput && searchForm){
                searchIconToggle.addEventListener('click', function(event) {
                    event.preventDefault();
                    if (!searchVisible) {
                        searchInput.style.display = 'inline-block';
                        setTimeout(() => { searchInput.style.width = '200px'; }, 0);
                        searchInput.focus();
                        searchVisible = true;
                    } else {
                        if (searchInput.value.trim() !== '') {
                            searchForm.submit();
                        } else {
                            searchInput.style.width = '0';
                            setTimeout(() => { searchInput.style.display = 'none'; }, 300);
                            searchVisible = false;
                        }
                    }
                });
                searchInput.addEventListener('keypress', function(event) {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        if (this.value.trim() !== '') { searchForm.submit(); }
                    }
                });
                document.addEventListener('click', function(event) {
                    if (searchVisible && !searchForm.contains(event.target) && event.target !== searchIconToggle && !searchIconToggle.contains(event.target)) {
                        searchInput.style.width = '0';
                        setTimeout(() => { searchInput.style.display = 'none'; }, 300);
                        searchVisible = false;
                    }
                });
            }

            // Script untuk AJAX Contact Modal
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
                        submitButton.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Mengirim...';

                        fetch('proses_kontak.php', {
                            method: 'POST',
                            body: formData,
                            headers: { 'X-Requested-With': 'XMLHttpRequest' }
                        })
                        .then(response => response.json())
                        .then(data => {
                            if (data.status === 'success') {
                                contactModalAlerts.innerHTML = `<div class="alert alert-success alert-dismissible fade show" role="alert">${data.message} <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
                                contactModalForm.reset();
                                // <?php if ($is_any_user_logged_in): ?>
                                // const defaultNameModal = "<?php echo htmlspecialchars(addslashes($current_fullname ?: $current_username)); ?>";
                                // const defaultEmailModal = "<?php echo htmlspecialchars(addslashes($current_email)); ?>";
                                // if(document.getElementById('modal_nama_pengirim')) document.getElementById('modal_nama_pengirim').value = defaultNameModal;
                                // if(document.getElementById('modal_email_pengirim')) document.getElementById('modal_email_pengirim').value = defaultEmailModal;
                                // <?php endif; ?>
                                setTimeout(() => {
                                    const modalInstance = bootstrap.Modal.getInstance(contactModalEl);
                                    if (modalInstance) modalInstance.hide();
                                    contactModalAlerts.innerHTML = '';
                                }, 3000);
                            } else {
                                let errorMessage = data.message || 'Terjadi kesalahan.';
                                if (data.errors && typeof data.errors === 'object') {
                                    errorMessage += '<ul class="mt-2 mb-0 text-start">';
                                    for (const field in data.errors) {
                                        errorMessage += `<li>${data.errors[field]}</li>`;
                                    }
                                    errorMessage += '</ul>';
                                }
                                contactModalAlerts.innerHTML = `<div class="alert alert-danger alert-dismissible fade show" role="alert">${errorMessage} <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
                            }
                        })
                        .catch(error => {
                            contactModalAlerts.innerHTML = `<div class="alert alert-danger alert-dismissible fade show" role="alert">Tidak dapat terhubung ke server. Silakan coba lagi. <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>`;
                            console.error('Error:', error);
                        })
                        .finally(() => {
                            submitButton.disabled = false;
                            submitButton.innerHTML = originalButtonText;
                        });
                    });
                }
                contactModalEl.addEventListener('hidden.bs.modal', function () {
                    if (contactModalAlerts) contactModalAlerts.innerHTML = '';
                });
            }
        });