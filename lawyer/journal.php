<?php
/**
 * LegalFlow - Lawyer Case Notebook & Journal
 * 
 * Secure, professional diary for legal notes, strategies, evidence logs,
 * and research. Includes POPIA security classification, billable hour tracking,
 * full-text search, and a beautiful legal pad user interface.
 */

ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/constants.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';

requireLawyerAuth();

$db = getDB();
$lawyerId = getCurrentLawyerId();
$lawyerName = getCurrentLawyerName();
$firmName = getSetting('firm_name');

// Get lawyer details
$stmt = $db->prepare("SELECT * FROM lawyers WHERE id = ?");
$stmt->execute([$lawyerId]);
$lawyer = $stmt->fetch(PDO::FETCH_ASSOC);
$hourlyRate = (float)($lawyer['hourly_rate'] ?: getSetting('default_hourly_rate', '1500.00'));

$message = '';
$messageType = '';

// ─── Handle CRUD Operations ───────────────────────────────────────────────
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
        // Verify CSRF token
        if (isset($_POST['csrf_token']) && !verifyCsrfToken($_POST['csrf_token'])) {
            $message = 'Security token expired. Please try again.';
            $messageType = 'error';
        } else {
            switch ($_POST['action']) {
                // ── Create New Journal Entry ───────────────────────────────
                case 'create_entry':
                    $title = trim($_POST['title'] ?? '');
                    $entryType = trim($_POST['entry_type'] ?? 'File Note');
                    $content = trim($_POST['content'] ?? '');
                    $securityLevel = trim($_POST['security_level'] ?? 'Confidential');
                    $billingStatus = trim($_POST['billing_status'] ?? 'Non-Billable');
                    $duration = ($billingStatus === 'Billable') ? (int)($_POST['duration_minutes'] ?? 0) : 0;
                    
                    // Client Linkage
                    $clientEmail = trim($_POST['client_email'] ?? '');
                    if ($clientEmail === 'new' && !empty($_POST['new_client_email'])) {
                        $clientEmail = trim($_POST['new_client_email']);
                    } elseif ($clientEmail === 'general' || $clientEmail === '') {
                        $clientEmail = null;
                    }

                    if (empty($title) || empty($content)) {
                        $message = 'Title and entry content cannot be blank.';
                        $messageType = 'error';
                    } else {
                        $stmt = $db->prepare("
                            INSERT INTO journal_entries 
                            (lawyer_id, client_email, title, entry_type, content, security_level, billing_status, duration_minutes)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $stmt->execute([$lawyerId, $clientEmail, $title, $entryType, $content, $securityLevel, $billingStatus, $duration]);
                        
                        $message = 'Journal entry logged successfully.';
                        $messageType = 'success';
                    }
                    break;

                // ── Delete Journal Entry ───────────────────────────────────
                case 'delete_entry':
                    $entryId = (int)($_POST['entry_id'] ?? 0);
                    $stmt = $db->prepare("
                        DELETE FROM journal_entries 
                        WHERE id = ? AND lawyer_id = ?
                    ");
                    $stmt->execute([$entryId, $lawyerId]);
                    
                    if ($stmt->rowCount() > 0) {
                        $message = 'Journal entry deleted.';
                        $messageType = 'success';
                    } else {
                        $message = 'Failed to delete. Entry not found.';
                        $messageType = 'error';
                    }
                    break;
            }
        }
    }
} catch (Exception $e) {
    error_log("LegalFlow Journal Error: " . $e->getMessage());
    $message = 'An error occurred. Please try again.';
    $messageType = 'error';
}

// ─── Fetch Distinct Linked Clients for Dropdown ───────────────────────────
$stmt = $db->prepare("
    SELECT DISTINCT client_email, client_name 
    FROM appointments 
    WHERE lawyer_id = ? AND client_email IS NOT NULL AND client_email != ''
    ORDER BY client_name ASC
");
$stmt->execute([$lawyerId]);
$linkedClients = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ─── Fetch Search Filters ─────────────────────────────────────────────────
$search = trim($_GET['search'] ?? '');
$filterType = trim($_GET['entry_type'] ?? '');
$filterSecurity = trim($_GET['security_level'] ?? '');

// ─── Fetch Ledger Statistics (Unfiltered) ─────────────────────────────────
// Total active matters (distinct clients in journal)
$stmt = $db->prepare("
    SELECT COUNT(DISTINCT client_email) FROM journal_entries 
    WHERE lawyer_id = ? AND client_email IS NOT NULL
");
$stmt->execute([$lawyerId]);
$activeMattersCount = (int)$stmt->fetchColumn();

// Total entries logged
$stmt = $db->prepare("SELECT COUNT(*) FROM journal_entries WHERE lawyer_id = ?");
$stmt->execute([$lawyerId]);
$totalEntriesCount = (int)$stmt->fetchColumn();

// Total Billable Hours & Accrued Fees
$stmt = $db->prepare("
    SELECT SUM(duration_minutes) FROM journal_entries 
    WHERE lawyer_id = ? AND billing_status = 'Billable'
");
$stmt->execute([$lawyerId]);
$totalBillableMinutes = (int)$stmt->fetchColumn();
$totalBillableHours = round($totalBillableMinutes / 60, 1);
$accruedLedgerFees = ($totalBillableMinutes / 60) * $hourlyRate;

// ─── Query Journal Entries with Filtering ────────────────────────────────
$sql = "SELECT * FROM journal_entries WHERE lawyer_id = ?";
$params = [$lawyerId];

if ($search !== '') {
    $sql .= " AND (title LIKE ? OR content LIKE ?)";
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if ($filterType !== '') {
    $sql .= " AND entry_type = ?";
    $params[] = $filterType;
}
if ($filterSecurity !== '') {
    $sql .= " AND security_level = ?";
    $params[] = $filterSecurity;
}

$sql .= " ORDER BY created_at DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

$csrftoken = generateCsrfToken();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Journal &amp; Case Notebook - <?= APP_NAME ?></title>
    <link rel="stylesheet" href="../assets/css/styles.css">
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'%3E%3Crect width='100' height='100' fill='%230a2647'/%3E%3Ctext x='50' y='68' font-size='50' text-anchor='middle' fill='%23c9a84c' font-family='serif'%3EL%3C/text%3E%3C/svg%3E">
</head>
<body>
    <!-- ─── Header ──────────────────────────────────────────────────────── -->
    <header class="site-header">
        <div class="container">
            <div class="header-content">
                <div class="logo">
                    <h1><?= APP_NAME ?></h1>
                    <span class="tagline"><?= htmlspecialchars($firmName) ?></span>
                </div>
                <nav>
                    <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                    <a href="calendar.php" class="btn btn-outline">Calendar</a>
                    <a href="clients.php" class="btn btn-outline">Clients</a>
                    <a href="journal.php" class="btn btn-outline" style="color:var(--gold);border-color:var(--gold);">Journal</a>
                    <a href="settings.php" class="btn btn-outline">Settings</a>
                    <a href="logout.php" class="btn btn-outline">Sign Out</a>
                </nav>
            </div>
        </div>
    </header>

    <!-- ─── Ledger Header Dashboard ──────────────────────────────────────── -->
    <div class="container" style="margin-top: 1.5rem;">
        <div class="ledger-header">
            <div class="ledger-brand">
                <h2>Case Notebook</h2>
                <p style="font-size:0.85rem;color:var(--gray-200);margin:0;">Attorney-Client Privileged Ledger</p>
            </div>
            <div class="ledger-stats-grid">
                <div>
                    <div class="ledger-stat-val"><?= $activeMattersCount ?></div>
                    <div class="ledger-stat-label">Active Matters</div>
                </div>
                <div>
                    <div class="ledger-stat-val"><?= $totalBillableHours ?> hrs</div>
                    <div class="ledger-stat-label">Logged Time</div>
                </div>
                <div>
                    <div class="ledger-stat-val"><?= CURRENCY ?><?= number_format($accruedLedgerFees, 2) ?></div>
                    <div class="ledger-stat-label">Accrued Value</div>
                </div>
                <div>
                    <div class="ledger-stat-val"><?= $totalEntriesCount ?></div>
                    <div class="ledger-stat-label">Total Notes</div>
                </div>
            </div>
        </div>

        <!-- ─── Messages ────────────────────────────────────────────────── -->
        <?php if (!empty($message)): ?>
            <div class="message message-<?= $messageType ?>"><?= $message ?></div>
        <?php endif; ?>

        <!-- ─── Main Two-Column Layout ──────────────────────────────────── -->
        <div class="journal-layout">
            
            <!-- Left Column: Legal Pad Notebook Editor -->
            <div class="legal-pad">
                <h3>New Notebook Entry</h3>
                <form method="POST" class="legal-pad-inputs">
                    <input type="hidden" name="action" value="create_entry">
                    <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">

                    <!-- Matter Association -->
                    <div class="form-group">
                        <label for="client_email">Link to Matter / Client</label>
                        <select name="client_email" id="client_email" onchange="toggleNewClientInput(this.value)" required>
                            <option value="general">-- General / Unlinked Note --</option>
                            <?php foreach ($linkedClients as $client): ?>
                                <option value="<?= htmlspecialchars($client['client_email']) ?>">
                                    <?= htmlspecialchars($client['client_name']) ?> (<?= htmlspecialchars($client['client_email']) ?>)
                                </option>
                            <?php endforeach; ?>
                            <option value="new">+ Link New Client Matter...</option>
                        </select>
                    </div>

                    <!-- Hidden input if linking to a new client matter -->
                    <div class="form-group hidden" id="new-client-group">
                        <label for="new_client_email">Client Email Reference <span class="required">*</span></label>
                        <input type="email" name="new_client_email" id="new_client_email" placeholder="client@example.com">
                    </div>

                    <!-- Grid row for Entry Type & Security Level -->
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label for="entry_type">Entry Type</label>
                            <select name="entry_type" id="entry_type" required>
                                <option value="File Note">File Note</option>
                                <option value="Legal Research">Legal Research</option>
                                <option value="Evidence Log">Evidence Log</option>
                                <option value="Strategy">Strategy</option>
                                <option value="Court Note">Court Note</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="security_level">Security Level (POPIA)</label>
                            <select name="security_level" id="security_level" required>
                                <option value="Confidential" selected>Confidential</option>
                                <option value="Privileged">Client-Privileged</option>
                                <option value="Highly Sensitive">Highly Sensitive</option>
                            </select>
                        </div>
                    </div>

                    <!-- Grid row for Billing Status & Slider -->
                    <div class="form-row two-col">
                        <div class="form-group">
                            <label for="billing_status">Billing Status</label>
                            <select name="billing_status" id="billing_status" onchange="toggleBillingSlider(this.value)" required>
                                <option value="Non-Billable">Non-Billable</option>
                                <option value="Billable">Billable Work</option>
                            </select>
                        </div>
                        <div class="form-group hidden" id="duration-group">
                            <label for="duration_minutes">Duration (Minutes)</label>
                            <div style="display:flex; align-items:center; gap:0.5rem;">
                                <input type="number" name="duration_minutes" id="duration_minutes" value="15" min="5" max="480" oninput="updateCalculatedValue(this.value)" style="width:70px; padding:0.4rem;">
                                <span style="font-size:0.8rem; color:var(--gray-400);">mins</span>
                            </div>
                        </div>
                    </div>

                    <!-- Display Dynamic Value for Billable Entries -->
                    <div class="hidden" id="dynamic-value-container" style="background:#e8f8f0; border-left:4px solid var(--green); padding:0.6rem 1rem; border-radius:4px; margin-bottom:1rem; font-size:0.85rem; color:#1a7a3a;">
                        Est. Billing: <strong id="dynamic-value">R0.00</strong> (@ <?= CURRENCY ?><?= number_format($hourlyRate, 0) ?>/hr)
                    </div>

                    <!-- Title -->
                    <div class="form-group">
                        <label for="title">Title / Subject <span class="required">*</span></label>
                        <input type="text" name="title" id="title" placeholder="e.g., Pre-Trial Strategy consultation notes" required>
                    </div>

                    <!-- Note Content -->
                    <div class="form-group">
                        <label for="content">Case Notes &amp; Thoughts <span class="required">*</span></label>
                        <textarea name="content" id="content" rows="10" placeholder="Type confidential client notes, relevant sections of law, or strategic directions here..." required></textarea>
                    </div>

                    <div style="text-align:right;">
                        <button type="submit" class="btn btn-primary" style="background:var(--navy);border-color:var(--navy);">
                            &#9998; Record Entry
                        </button>
                    </div>
                </form>
            </div>

            <!-- Right Column: Timeline / History Ledger -->
            <div>
                <!-- Search & Filters -->
                <form method="GET" class="journal-search">
                    <div>
                        <input type="text" name="search" placeholder="Search keywords..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div>
                        <select name="entry_type" onchange="this.form.submit()">
                            <option value="">-- All Types --</option>
                            <option value="File Note" <?= $filterType === 'File Note' ? 'selected' : '' ?>>File Note</option>
                            <option value="Legal Research" <?= $filterType === 'Legal Research' ? 'selected' : '' ?>>Legal Research</option>
                            <option value="Evidence Log" <?= $filterType === 'Evidence Log' ? 'selected' : '' ?>>Evidence Log</option>
                            <option value="Strategy" <?= $filterType === 'Strategy' ? 'selected' : '' ?>>Strategy</option>
                            <option value="Court Note" <?= $filterType === 'Court Note' ? 'selected' : '' ?>>Court Note</option>
                            <option value="Other" <?= $filterType === 'Other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div>
                        <select name="security_level" onchange="this.form.submit()">
                            <option value="">-- All Security --</option>
                            <option value="Confidential" <?= $filterSecurity === 'Confidential' ? 'selected' : '' ?>>Confidential</option>
                            <option value="Privileged" <?= $filterSecurity === 'Privileged' ? 'selected' : '' ?>>Client-Privileged</option>
                            <option value="Highly Sensitive" <?= $filterSecurity === 'Highly Sensitive' ? 'selected' : '' ?>>Highly Sensitive</option>
                        </select>
                    </div>
                </form>

                <!-- Timeline of Entries -->
                <div class="journal-timeline">
                    <?php if (empty($entries)): ?>
                        <div class="empty-journal">
                            <p style="font-size:1.1rem;margin-bottom:0.5rem;">No notebook entries found.</p>
                            <p style="font-size:0.9rem;color:var(--gray-300);">Use the editor on the left to add your first case file note or legal strategy.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($entries as $entry): ?>
                            <?php
                            $stampClass = match($entry['security_level']) {
                                'Privileged' => 'stamp-privileged',
                                'Highly Sensitive' => 'stamp-sensitive',
                                default => 'stamp-confidential'
                            };
                            $securityClass = match($entry['security_level']) {
                                'Privileged' => 'security-privileged',
                                'Highly Sensitive' => 'security-sensitive',
                                default => ''
                            };
                            $stampLabel = ($entry['security_level'] === 'Privileged') ? 'ATTORNEY-CLIENT PRIVILEGED' : $entry['security_level'];
                            ?>
                            <div class="journal-card <?= $securityClass ?>">
                                <div class="journal-card-header">
                                    <div>
                                        <span class="stamp <?= $stampClass ?>"><?= $stampLabel ?></span>
                                        <h4 class="journal-card-title"><?= htmlspecialchars($entry['title']) ?></h4>
                                    </div>
                                    <div>
                                        <?php if ($entry['billing_status'] === 'Billable'): ?>
                                            <?php 
                                            $billingVal = ($entry['duration_minutes'] / 60) * $hourlyRate;
                                            ?>
                                            <span class="billable-pill" title="Hourly Rate: <?= CURRENCY ?><?= number_format($hourlyRate, 0) ?>">
                                                &#128178; Billable (<?= $entry['duration_minutes'] ?>m &middot; <?= CURRENCY ?><?= number_format($billingVal, 2) ?>)
                                            </span>
                                        <?php else: ?>
                                            <span class="non-billable-pill">Non-Billable</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="journal-card-meta">
                                    <span style="background:var(--navy); color:var(--gold); font-size:0.75rem; padding:0.1rem 0.4rem; border-radius:4px; font-weight:600;">
                                        <?= strtoupper($entry['entry_type']) ?>
                                    </span>
                                    <span>&middot;</span>
                                    <span><?= date('d M Y, H:i', strtotime($entry['created_at'])) ?></span>
                                    <?php if (!empty($entry['client_email'])): ?>
                                        <span>&middot;</span>
                                        <span style="color:var(--navy-light);">
                                            <strong>Matter:</strong> <?= htmlspecialchars($entry['client_email']) ?>
                                        </span>
                                    <?php endif; ?>
                                </div>

                                <div class="journal-card-body"><?= htmlspecialchars($entry['content']) ?></div>

                                <!-- Action bar -->
                                <div style="margin-top: 1rem; border-top: 1px solid var(--gray-100); padding-top: 0.5rem; display: flex; justify-content: flex-end;">
                                    <form method="POST" onsubmit="return confirm('Delete this notebook entry permanently? This action is irreversible.')">
                                        <input type="hidden" name="action" value="delete_entry">
                                        <input type="hidden" name="entry_id" value="<?= $entry['id'] ?>">
                                        <input type="hidden" name="csrf_token" value="<?= $csrftoken ?>">
                                        <button type="submit" class="btn btn-sm btn-outline btn-danger" style="padding:0.25rem 0.6rem; font-size:0.75rem; border:none; background:transparent; color:var(--red);">
                                            &#128465; Delete Note
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

        </div>
    </div>

    <!-- ─── Footer ──────────────────────────────────────────────────────── -->
    <footer class="site-footer" style="margin-top: 3rem;">
        <div class="container">
            <div class="footer-bottom">
                <p>&copy; <?= date('Y') ?> <?= APP_NAME ?>. All rights reserved. | v<?= APP_VERSION ?></p>
            </div>
        </div>
    </footer>

    <!-- ─── Client Toggles & Dynamic Billing Logic ──────────────────────── -->
    <script>
        function toggleNewClientInput(value) {
            const group = document.getElementById('new-client-group');
            const input = document.getElementById('new_client_email');
            if (value === 'new') {
                group.classList.remove('hidden');
                input.required = true;
            } else {
                group.classList.add('hidden');
                input.required = false;
                input.value = '';
            }
        }

        function toggleBillingSlider(value) {
            const group = document.getElementById('duration-group');
            const valueContainer = document.getElementById('dynamic-value-container');
            const durationInput = document.getElementById('duration_minutes');
            
            if (value === 'Billable') {
                group.classList.remove('hidden');
                valueContainer.classList.remove('hidden');
                updateCalculatedValue(durationInput.value);
            } else {
                group.classList.add('hidden');
                valueContainer.classList.add('hidden');
            }
        }

        const hourlyRate = <?= $hourlyRate ?>;

        function updateCalculatedValue(minutes) {
            const display = document.getElementById('dynamic-value');
            const mins = parseInt(minutes) || 0;
            const fee = (mins / 60) * hourlyRate;
            
            // Format currency in ZAR format
            display.innerText = 'R' + fee.toLocaleString('en-ZA', {
                minimumFractionDigits: 2,
                maximumFractionDigits: 2
            });
        }
    </script>
</body>
</html>
