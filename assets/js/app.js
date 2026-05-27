/**
 * LegalFlow - Client-Side Application Script
 * 
 * Handles:
 * - PWA registration & offline detection
 * - Lawyer selection & slot loading
 * - File upload management
 * - Offline booking fallback
 * - Form validation (SA phone numbers)
 * 
 * @version 1.0.0
 */

(function() {
    'use strict';

    // ─── PWA Registration ─────────────────────────────────────────────────
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', async () => {
            try {
                const registration = await navigator.serviceWorker.register('service-worker.js');
                console.log('LegalFlow: ServiceWorker registered successfully');
            } catch (err) {
                console.warn('LegalFlow: ServiceWorker registration failed:', err);
            }
        });
    }

    // ─── Online/Offline Detection ─────────────────────────────────────────
    const offlineBanner = document.getElementById('offline-banner');

    function updateOnlineStatus() {
        if (navigator.onLine) {
            if (offlineBanner) {
                offlineBanner.classList.add('hidden');
            }
            // Sync any pending offline bookings
            if (window.OfflineDB) {
                OfflineDB.syncPendingBookings().then(result => {
                    if (result.synced > 0) {
                        console.log(`LegalFlow: Synced ${result.synced} offline bookings`);
                        showNotification(`${result.synced} booking(s) synced successfully!`, 'success');
                    }
                }).catch(err => {
                    console.error('LegalFlow: Sync failed:', err);
                });
            }
        } else {
            if (offlineBanner) {
                offlineBanner.classList.remove('hidden');
            }
        }
    }

    window.addEventListener('online', updateOnlineStatus);
    window.addEventListener('offline', updateOnlineStatus);

    // Check initial state
    updateOnlineStatus();

    // ─── Slot Loading ─────────────────────────────────────────────────────
    const lawyerRadios = document.querySelectorAll('input[name="lawyer_id"]');
    const dateInput = document.getElementById('appointment_date');
    const timeSelect = document.getElementById('appointment_time');
    const slotsLoading = document.getElementById('slots-loading');

    /**
     * Fetch and populate available time slots for the selected lawyer and date.
     */
    async function loadAvailableSlots() {
        const selectedLawyer = document.querySelector('input[name="lawyer_id"]:checked');
        const selectedDate = dateInput ? dateInput.value : '';

        if (!selectedLawyer || !selectedDate) {
            if (timeSelect) {
                timeSelect.disabled = true;
                timeSelect.innerHTML = '<option value="">Select a lawyer and date first</option>';
            }
            return;
        }

        if (timeSelect) {
            timeSelect.disabled = true;
            timeSelect.innerHTML = '<option value="">Loading...</option>';
        }
        if (slotsLoading) {
            slotsLoading.classList.remove('hidden');
        }

        try {
            const response = await fetch(`index.php?ajax=slots&lawyer_id=${selectedLawyer.value}&date=${selectedDate}`);
            const data = await response.json();

            if (slotsLoading) {
                slotsLoading.classList.add('hidden');
            }

            if (timeSelect) {
                timeSelect.innerHTML = '<option value="">Select a time...</option>';

                if (data.slots && data.slots.length > 0) {
                    data.slots.forEach(slot => {
                        const option = document.createElement('option');
                        option.value = slot;
                        option.textContent = slot;
                        timeSelect.appendChild(option);
                    });
                    timeSelect.disabled = false;
                } else {
                    timeSelect.innerHTML = '<option value="">No available slots for this date</option>';
                    timeSelect.disabled = true;
                }
            }
        } catch (err) {
            console.error('LegalFlow: Failed to load slots:', err);
            if (slotsLoading) {
                slotsLoading.classList.add('hidden');
            }
            if (timeSelect) {
                timeSelect.disabled = true;
                timeSelect.innerHTML = '<option value="">Error loading slots</option>';
            }
        }
    }

    // Bind slot loading events
    if (lawyerRadios) {
        lawyerRadios.forEach(radio => {
            radio.addEventListener('change', loadAvailableSlots);
        });
    }

    if (dateInput) {
        dateInput.addEventListener('change', loadAvailableSlots);
    }

    // Set default date to tomorrow
    if (dateInput) {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        dateInput.value = tomorrow.toISOString().split('T')[0];
        dateInput.min = new Date().toISOString().split('T')[0];

        // Trigger slot loading if a lawyer is selected
        const selectedLawyer = document.querySelector('input[name="lawyer_id"]:checked');
        if (selectedLawyer) {
            loadAvailableSlots();
        }
    }

    // ─── Lawyer Card Selection ────────────────────────────────────────────
    const lawyerCards = document.querySelectorAll('.lawyer-card');
    lawyerCards.forEach(card => {
        card.addEventListener('click', function() {
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = true;
                // Trigger change event
                const event = new Event('change', { bubbles: true });
                radio.dispatchEvent(event);
            }
            // Scroll to next step on mobile
            const nextStep = this.closest('.form-step').nextElementSibling;
            if (nextStep && window.innerWidth <= 768) {
                nextStep.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    });

    // ─── File Upload Management ───────────────────────────────────────────
    let fileCount = 1;
    const maxFiles = 3;

    window.addFileUpload = function() {
        if (fileCount >= maxFiles) {
            showNotification(`Maximum ${maxFiles} files allowed.`, 'info');
            return;
        }

        const container = document.getElementById('file-upload-container');
        const newRow = document.createElement('div');
        newRow.className = 'file-upload-row';
        newRow.innerHTML = `
            <input type="file" name="documents[]" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png" class="file-input">
            <button type="button" class="btn-remove-file" onclick="removeFileUpload(this)">&times;</button>
        `;
        container.appendChild(newRow);
        fileCount++;
    };

    window.removeFileUpload = function(button) {
        const row = button.closest('.file-upload-row');
        if (row) {
            row.remove();
            fileCount--;
        }
    };

    // ─── Form Validation ──────────────────────────────────────────────────
    const bookingForm = document.getElementById('booking-form');
    if (bookingForm) {
        bookingForm.addEventListener('submit', async function(e) {
            const phoneInput = document.getElementById('client_phone');
            if (phoneInput) {
                // Basic SA phone validation
                const phone = phoneInput.value.replace(/[\s\-\()]/g, '');
                if (!/^(\+27|0|27)\d{9}$/.test(phone)) {
                    e.preventDefault();
                    showNotification('Please enter a valid South African phone number (e.g., 0712345678).', 'error');
                    phoneInput.focus();
                    phoneInput.classList.add('error');
                    return;
                }
                phoneInput.classList.remove('error');
            }

            // Check if offline
            if (!navigator.onLine) {
                e.preventDefault();

                // Save to IndexedDB
                try {
                    const formData = new FormData(this);
                    const bookingData = {};
                    for (const [key, value] of formData.entries()) {
                        bookingData[key] = value;
                    }

                    await OfflineDB.saveBooking(bookingData);
                    showNotification('You are offline. Your booking has been saved and will be sent automatically when you reconnect.', 'info');

                    // Reset form
                    this.reset();
                } catch (err) {
                    console.error('LegalFlow: Offline save failed:', err);
                    showNotification('Failed to save booking offline. Please try again when connected.', 'error');
                }
            }
        });
    }

    // ─── Notification System ──────────────────────────────────────────────
    function showNotification(message, type) {
        const existing = document.querySelector('.toast-notification');
        if (existing) {
            existing.style.animation = 'toastOut 0.3s ease';
            setTimeout(() => existing.remove(), 300);
        }

        const colors = {
            success: '#27ae60',
            error: '#c0392b',
            info: '#2980b9',
            warning: '#e67e22'
        };

        const toast = document.createElement('div');
        toast.className = 'toast-notification';
        toast.style.background = colors[type] || '#333';
        toast.textContent = message;
        document.body.appendChild(toast);

        setTimeout(() => {
            toast.style.animation = 'toastOut 0.35s ease';
            setTimeout(() => toast.remove(), 350);
        }, 5000);
    }

    window.showNotification = showNotification;

    console.log('LegalFlow: App initialised successfully');
})();
