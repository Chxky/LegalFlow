/**
 * LegalFlow - Offline Database (IndexedDB)
 * 
 * Provides offline storage for booking data when the user has no internet.
 * Automatically syncs pending bookings when connectivity is restored.
 * Critical for rural South Africa where 2G/3G coverage is patchy.
 * 
 * @version 1.0.0
 */

const OfflineDB = (function() {
    'use strict';

    const DB_NAME = 'LegalFlowOffline';
    const DB_VERSION = 1;
    const STORE_NAME = 'pendingBookings';

    let dbInstance = null;

    /**
     * Open (or create) the IndexedDB database.
     * @returns {Promise<IDBDatabase>}
     */
    function openDB() {
        return new Promise((resolve, reject) => {
            if (dbInstance) {
                resolve(dbInstance);
                return;
            }

            if (!window.indexedDB) {
                reject(new Error('IndexedDB is not supported in this browser.'));
                return;
            }

            const request = indexedDB.open(DB_NAME, DB_VERSION);

            request.onerror = () => {
                reject(new Error('Failed to open offline database.'));
            };

            request.onupgradeneeded = (event) => {
                const db = event.target.result;
                if (!db.objectStoreNames.contains(STORE_NAME)) {
                    // Create object store with auto-incrementing ID
                    const store = db.createObjectStore(STORE_NAME, {
                        keyPath: 'id',
                        autoIncrement: true
                    });
                    // Index by status for easy querying
                    store.createIndex('status', 'status', { unique: false });
                    store.createIndex('created_at', 'created_at', { unique: false });
                }
                dbInstance = db;
            };

            request.onsuccess = (event) => {
                dbInstance = event.target.result;
                resolve(dbInstance);
            };
        });
    }

    /**
     * Save a booking to the offline queue.
     * @param {Object} bookingData - The booking form data
     * @returns {Promise<number>} The ID of the saved booking
     */
    async function saveBooking(bookingData) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const transaction = db.transaction([STORE_NAME], 'readwrite');
            const store = transaction.objectStore(STORE_NAME);

            // Add metadata
            bookingData.status = 'pending_sync';
            bookingData.created_at = new Date().toISOString();
            bookingData.retry_count = 0;
            bookingData.last_error = '';

            const request = store.add(bookingData);

            request.onsuccess = () => {
                resolve(request.result);
            };

            request.onerror = () => {
                reject(new Error('Failed to save booking offline.'));
            };

            transaction.oncomplete = () => {
                // Try to register a background sync if available
                if ('serviceWorker' in navigator && 'SyncManager' in window) {
                    navigator.serviceWorker.ready.then(registration => {
                        registration.sync.register('sync-bookings').catch(err => {
                            console.warn('Background sync registration failed:', err);
                        });
                    });
                }
            };
        });
    }

    /**
     * Get all pending bookings that need to be synced.
     * @returns {Promise<Array>}
     */
    async function getPendingBookings() {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const transaction = db.transaction([STORE_NAME], 'readonly');
            const store = transaction.objectStore(STORE_NAME);
            const index = store.index('status');
            const request = index.getAll('pending_sync');

            request.onsuccess = () => {
                resolve(request.result || []);
            };

            request.onerror = () => {
                reject(new Error('Failed to retrieve pending bookings.'));
            };
        });
    }

    /**
     * Get all offline bookings (for display purposes).
     * @returns {Promise<Array>}
     */
    async function getAllBookings() {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const transaction = db.transaction([STORE_NAME], 'readonly');
            const store = transaction.objectStore(STORE_NAME);
            const request = store.getAll();

            request.onsuccess = () => {
                resolve(request.result || []);
            };

            request.onerror = () => {
                reject(new Error('Failed to retrieve bookings.'));
            };
        });
    }

    /**
     * Mark a booking as synced (remove from pending queue).
     * @param {number} id - The offline booking ID
     * @returns {Promise<boolean>}
     */
    async function markSynced(id) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const transaction = db.transaction([STORE_NAME], 'readwrite');
            const store = transaction.objectStore(STORE_NAME);
            const request = store.delete(id);

            request.onsuccess = () => resolve(true);
            request.onerror = () => reject(new Error('Failed to update booking status.'));
        });
    }

    /**
     * Update retry count and error for a failed sync attempt.
     * @param {number} id - The offline booking ID
     * @param {string} error - The error message
     * @returns {Promise<boolean>}
     */
    async function markSyncFailed(id, error) {
        const db = await openDB();
        return new Promise((resolve, reject) => {
            const transaction = db.transaction([STORE_NAME], 'readwrite');
            const store = transaction.objectStore(STORE_NAME);
            const getRequest = store.get(id);

            getRequest.onsuccess = () => {
                const data = getRequest.result;
                if (data) {
                    data.retry_count = (data.retry_count || 0) + 1;
                    data.last_error = error;
                    data.last_attempt = new Date().toISOString();

                    // If too many retries, mark as failed
                    if (data.retry_count >= 5) {
                        data.status = 'failed';
                    }

                    store.put(data);
                }
                resolve(true);
            };

            getRequest.onerror = () => {
                reject(new Error('Failed to update sync status.'));
            };
        });
    }

    /**
     * Sync all pending bookings to the server.
     * Called when connectivity is restored.
     * @returns {Promise<{synced: number, failed: number}>}
     */
    async function syncPendingBookings() {
        const pending = await getPendingBookings();
        let synced = 0;
        let failed = 0;

        for (const booking of pending) {
            try {
                const formData = new FormData();
                for (const [key, value] of Object.entries(booking)) {
                    if (key !== 'id' && key !== 'status' && key !== 'created_at' &&
                        key !== 'retry_count' && key !== 'last_error' && key !== 'last_attempt') {
                        formData.append(key, value);
                    }
                }
                formData.append('action', 'book');

                const response = await fetch('api/api.php', {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    await markSynced(booking.id);
                    synced++;
                } else {
                    await markSyncFailed(booking.id, result.message || 'Server error');
                    failed++;
                }
            } catch (err) {
                await markSyncFailed(booking.id, err.message);
                failed++;
            }
        }

        return { synced, failed };
    }

    /**
     * Count pending bookings (for badge display).
     * @returns {Promise<number>}
     */
    async function countPending() {
        const pending = await getPendingBookings();
        return pending.length;
    }

    // Public API
    return {
        saveBooking,
        getPendingBookings,
        getAllBookings,
        markSynced,
        markSyncFailed,
        syncPendingBookings,
        countPending,
        openDB
    };
})();
