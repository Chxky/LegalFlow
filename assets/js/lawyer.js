/**
 * LegalFlow - Lawyer Dashboard Script
 * 
 * Handles dashboard interactivity:
 * - Complete appointment modal (duration input, fee calculation)
 * - Notes saving (auto-save)
 * - Calendar view navigation
 * - Confirmation dialogs
 * 
 * @version 1.0.0
 */

(function() {
    'use strict';

    // ─── Complete Appointment Modal ──────────────────────────────────────
    const completeModal = document.getElementById('complete-modal');
    const completeForm = document.getElementById('complete-form');
    const durationSlider = document.getElementById('duration-slider');
    const durationInput = document.getElementById('duration-minutes');
    const hourlyRateInput = document.getElementById('hourly-rate');
    const feeDisplay = document.getElementById('calculated-fee');

    /**
     * Open the complete appointment modal.
     * @param {number} appointmentId
     * @param {number} hourlyRate
     */
    window.openCompleteModal = function(appointmentId, hourlyRate) {
        if (completeModal) {
            completeModal.classList.add('active');
            document.getElementById('complete-appointment-id').value = appointmentId;
            if (hourlyRateInput) {
                hourlyRateInput.value = hourlyRate || 0;
            }
            // Reset to 30 minutes default
            if (durationSlider) durationSlider.value = 30;
            if (durationInput) durationInput.value = 30;
            if (feeDisplay) feeDisplay.textContent = 'R' + ((30 / 60) * (hourlyRate || 0)).toFixed(2);
            updateFeePreview();
        }
    };

    /** Close the modal */
    window.closeCompleteModal = function() {
        if (completeModal) {
            completeModal.classList.remove('active');
        }
    };

    /**
     * Update the fee preview when duration changes.
     */
    function updateFeePreview() {
        if (!feeDisplay || !hourlyRateInput || !durationSlider) return;

        const minutes = parseInt(durationSlider.value) || 0;
        const rate = parseFloat(hourlyRateInput.value) || 0;
        const fee = (minutes / 60) * rate;

        feeDisplay.textContent = 'R' + fee.toFixed(2);

        if (durationInput) {
            durationInput.value = minutes;
        }
    }

    if (durationSlider) {
        durationSlider.addEventListener('input', updateFeePreview);
    }

    if (durationInput) {
        durationInput.addEventListener('input', function() {
            const val = parseInt(this.value) || 0;
            const clamped = Math.max(5, Math.min(480, val));
            if (durationSlider) durationSlider.value = clamped;
            updateFeePreview();
        });
    }

    // Close modal on overlay click
    if (completeModal) {
        completeModal.addEventListener('click', function(e) {
            if (e.target === this) {
                closeCompleteModal();
            }
        });
    }

    // ─── Notes Auto-Save ──────────────────────────────────────────────────
    const notesForms = document.querySelectorAll('.notes-form');
    notesForms.forEach(form => {
        const textarea = form.querySelector('textarea');
        const saveBtn = form.querySelector('.save-notes-btn');

        if (textarea && saveBtn) {
            let saveTimeout;

            textarea.addEventListener('input', function() {
                clearTimeout(saveTimeout);
                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving...';

                saveTimeout = setTimeout(() => {
                    form.submit();
                }, 2000);
            });
        }
    });

    // ─── Cancel Appointment Confirmation ──────────────────────────────────
    window.confirmCancel = function(form) {
        if (confirm('Are you sure you want to cancel this appointment? The client will be notified.')) {
            form.submit();
        }
    };

    // ─── Send Manual Reminder ─────────────────────────────────────────────
    window.sendReminder = async function(appointmentId) {
        try {
            const response = await fetch('dashboard.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'send_reminder',
                    appointment_id: appointmentId,
                    csrf_token: document.querySelector('[name="csrf_token"]')?.value || ''
                })
            });
            const data = await response.text();
            showNotification('Reminder sent successfully!', 'success');
        } catch (err) {
            showNotification('Failed to send reminder.', 'error');
        }
    };

    // ─── Calendar Navigation ──────────────────────────────────────────────
    const calendarNav = document.querySelector('.calendar-nav');
    if (calendarNav) {
        const prevBtn = calendarNav.querySelector('.prev-month');
        const nextBtn = calendarNav.querySelector('.next-month');

        if (prevBtn) {
            prevBtn.addEventListener('click', function(e) {
                const monthParam = new URLSearchParams(window.location.search).get('month');
                const currentMonth = monthParam ? parseInt(monthParam) : new Date().getMonth();
                const targetMonth = currentMonth - 1;
                const searchParams = new URLSearchParams(window.location.search);
                searchParams.set('month', targetMonth);
                window.location.search = searchParams.toString();
            });
        }

        if (nextBtn) {
            nextBtn.addEventListener('click', function(e) {
                const monthParam = new URLSearchParams(window.location.search).get('month');
                const currentMonth = monthParam ? parseInt(monthParam) : new Date().getMonth();
                const targetMonth = currentMonth + 1;
                const searchParams = new URLSearchParams(window.location.search);
                searchParams.set('month', targetMonth);
                window.location.search = searchParams.toString();
            });
        }
    }

    // ─── Print Invoice ───────────────────────────────────────────────────
    window.printInvoice = function(invoiceUrl) {
        if (invoiceUrl) {
            const printWindow = window.open(invoiceUrl, '_blank');
            if (printWindow) {
                printWindow.onload = function() {
                    setTimeout(() => printWindow.print(), 500);
                };
            }
        }
    };

    // ─── Quick Status Update via AJAX ─────────────────────────────────────
    window.quickUpdateStatus = async function(appointmentId, status) {
        if (status === 'cancelled' && !confirm('Cancel this appointment?')) {
            return;
        }

        try {
            const response = await fetch('dashboard.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({
                    action: 'quick_status',
                    appointment_id: appointmentId,
                    status: status,
                    csrf_token: document.querySelector('[name="csrf_token"]')?.value || ''
                })
            });
            const data = await response.text();
            // Reload to reflect changes
            window.location.reload();
        } catch (err) {
            showNotification('Failed to update status.', 'error');
        }
    };

    console.log('LegalFlow: Lawyer dashboard script initialised');
})();
