<?php
ob_start();

define('LEGALFLOW', true);
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
requireLawyerAuth(); // Ensure logged in
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>WhatsApp Hub – LegalFlow</title>
    <link rel="stylesheet" href="../assets/css/styles.css">
</head>
<body>
    <?php include '../includes/header.php'; ?>
    <div class="dash-header">
        <div class="header-content">
            <h2>WhatsApp Communication Hub</h2>
            <div class="user-info">Logged in as <?= htmlspecialchars($_SESSION['lawyer_name'] ?? 'Lawyer'); ?></div>
        </div>
    </div>
    <div class="container whatsapp-container">
        <div class="whatsapp-contact-list">
            <h4>Contacts</h4>
            <ul>
                <?php
                // Fetch distinct client phone numbers we have messages with
                $stmt = $pdo->prepare("SELECT DISTINCT client_phone FROM whatsapp_messages WHERE lawyer_id = ? ORDER BY client_phone");
                $stmt->execute([$_SESSION['lawyer_id']]);
                $contacts = $stmt->fetchAll(PDO::FETCH_COLUMN);
                foreach ($contacts as $phone) {
                    echo "<li class='contact-item' data-phone='" . htmlspecialchars($phone) . "'>" . htmlspecialchars($phone) . "</li>";
                }
                ?>
            </ul>
        </div>
        <div class="whatsapp-message-view">
            <h4 id="chat-with">Select a contact</h4>
            <div class="whatsapp-message-list" id="message-list"></div>
            <form id="whatsapp-form" class="whatsapp-input" method="post" action="../api/send_whatsapp.php">
                <input type="hidden" name="client_phone" id="client_phone" value="" />
                <textarea name="message_body" placeholder="Type a message..." required></textarea>
                <button type="submit" class="btn btn-primary">Send</button>
            </form>
        </div>
    </div>
    <?php include '../includes/footer.php'; ?>
    <script>
        // Simple client‑side logic to load messages for selected contact
        document.querySelectorAll('.contact-item').forEach(item => {
            item.addEventListener('click', () => {
                const phone = item.dataset.phone;
                document.getElementById('client_phone').value = phone;
                document.getElementById('chat-with').textContent = 'Chat with ' + phone;
                fetch('../api/fetch_whatsapp.php?phone=' + encodeURIComponent(phone))
                    .then(res => res.json())
                    .then(data => {
                        const list = document.getElementById('message-list');
                        list.innerHTML = '';
                        data.forEach(msg => {
                            const div = document.createElement('div');
                            div.className = 'whatsapp-message ' + (msg.direction === 'outbound' ? 'outbound' : 'inbound');
                            div.textContent = msg.message_body;
                            list.appendChild(div);
                        });
                    });
            });
        });
    </script>
</body>
</html>
