<?php
// ============================================
// chatbot.php — AI Chat Interface (Functional Sidebar Redesign)
// Notun Alo Recycling Platform
// ============================================
require_once 'includes/config.php';
ob_start();
requireLogin();


$user     = getCurrentUser($pdo);
$userName = e($user['name'] ?? 'User');
$userPts  = getUserPoints($pdo, (int)($user['id'] ?? 0));
$currentLang = $_SESSION['lang'] ?? 'en';
?>
<!DOCTYPE html>
<html lang="<?= $currentLang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= $lang['ai_assistant'] ?? 'EcoBot' ?> — Notun Alo</title>
   
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/tabler-icons.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">


    <style>
        :root {
            --brand-dark: #0A2E1E;
            --brand-primary: #1D9E75;
            --brand-light: #E6F5EE;
            --brand-border: #6EE7B7;
            --text-primary: #111827;
            --text-secondary: #4B5563;
            --text-muted: #9CA3AF;
            --border: #E5E7EB;
            --bg-page: #F5F7F2;
            --bg-sidebar: #FFFFFF;
            --bg-chat: #F9FAFB;
            --bg-subtle: #F3F4F6;
        }


        /* ===== PREMIUM DARK MODE ===== */
        body.dark-mode {
            --bg-page: #080f09;
            --bg-sidebar: #0d1610;
            --bg-chat: #0b120c;
            --bg-subtle: #0f1a10;
            --text-primary: #E2E8F0;
            --text-secondary: #94A3B8;
            --text-muted: #64748B;
            --border: #1e3222;
            --brand-light: #0d2416;
            --brand-border: #1a4a2a;
            --brand-primary: #34d399;
        }
        body.dark-mode .app-shell { background: var(--bg-page) !important; border-top-color: var(--border) !important; }
        body.dark-mode .sidebar { background: var(--bg-sidebar) !important; border-right-color: var(--border) !important; }
        body.dark-mode .sidebar-header { border-bottom-color: var(--border) !important; }
        body.dark-mode .chat-item:hover { background: rgba(52,211,153,0.05) !important; }
        body.dark-mode .chat-item.active { background: #0d2416 !important; border-color: #1a4a2a !important; }
        body.dark-mode .chat-icon { background: #0d2416 !important; }
        body.dark-mode .main-chat { background: var(--bg-chat) !important; }
        body.dark-mode .chat-header { background: var(--bg-sidebar) !important; border-bottom-color: var(--border) !important; }
        body.dark-mode .ai-bubble { background: var(--bg-sidebar) !important; border-color: var(--border) !important; }
        body.dark-mode .chip { background: var(--bg-sidebar) !important; border-color: var(--border) !important; color: var(--text-secondary) !important; }
        body.dark-mode .chip:hover { border-color: var(--brand-primary) !important; color: var(--brand-primary) !important; background: #0d2416 !important; }
        body.dark-mode .input-bar { background: var(--bg-sidebar) !important; border-top-color: var(--border) !important; }
        body.dark-mode .text-input-wrap { background: var(--bg-chat) !important; border-color: var(--border) !important; }
        body.dark-mode #chatInput { color: var(--text-primary) !important; }
        body.dark-mode .suggest-card { background: var(--bg-sidebar) !important; border-color: var(--border) !important; }
        body.dark-mode .suggest-card:hover { border-color: var(--brand-primary) !important; box-shadow: 0 8px 20px rgba(0,0,0,0.4) !important; }
        body.dark-mode .btn-send:disabled { background: #1e3222 !important; }


        * { margin: 0; padding: 0; box-sizing: border-box; -webkit-font-smoothing: antialiased; }
        body { font-family: 'Inter', sans-serif; background: var(--bg-page); height: 100vh; overflow: hidden; display: flex; flex-direction: column; transition: background-color 0.4s ease; }


        .app-shell { flex: 1; display: flex; overflow: hidden; background: white; border-top: 1px solid var(--border); }
       
        /* SIDEBAR */
        .sidebar { width: 320px; border-right: 1px solid var(--border); display: flex; flex-direction: column; background: var(--bg-sidebar); }
        .sidebar-header { padding: 24px; border-bottom: 1px solid var(--border); }
        .btn-new-chat { width: 100%; height: 44px; background: var(--brand-primary); color: white; border: none; border-radius: 12px; font-weight: 600; font-size: 14px; cursor: pointer; display: flex; align-items: center; justify-content: center; gap: 8px; transition: 0.2s; }
        .btn-new-chat:hover { background: #065F46; transform: translateY(-1px); }
       
        .chat-list { flex: 1; overflow-y: auto; padding: 12px; }
        .chat-item { padding: 12px 16px; border-radius: 12px; cursor: pointer; transition: 0.2s; margin-bottom: 4px; display: flex; align-items: center; gap: 12px; border: 1px solid transparent; }
        .chat-item:hover { background: var(--bg-subtle); }
        .chat-item.active { background: var(--brand-light); border-color: var(--brand-border); }
        .chat-item.active .chat-icon { background: var(--brand-primary); color: white; }
        .chat-icon { width: 36px; height: 36px; background: var(--bg-subtle); border-radius: 10px; display: flex; align-items: center; justify-content: center; color: var(--brand-primary); font-size: 18px; }
        .chat-info { flex: 1; min-width: 0; }
        .chat-title { font-size: 14px; font-weight: 600; color: var(--text-primary); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .chat-meta { font-size: 12px; color: var(--text-muted); margin-top: 2px; }


        /* MAIN CHAT AREA */
        .main-chat { flex: 1; display: flex; flex-direction: column; background: var(--bg-chat); position: relative; }
        .chat-header { height: 72px; background: white; border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 32px; }
        .ai-info { display: flex; align-items: center; gap: 12px; }
        .ai-avatar { width: 40px; height: 40px; background: var(--brand-light); border: 1.5px solid var(--brand-border); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--brand-primary); }
        .status-pill { display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--brand-primary); font-weight: 600; background: var(--brand-light); padding: 4px 12px; border-radius: 99px; }
        .status-dot { width: 6px; height: 6px; background: var(--brand-primary); border-radius: 50%; }


        .message-viewport { flex: 1; overflow-y: auto; padding: 40px; display: flex; flex-direction: column; gap: 24px; max-width: 1000px; margin: 0 auto; width: 100%; }
        .message-viewport::-webkit-scrollbar { width: 6px; }
        .message-viewport::-webkit-scrollbar-thumb { background: #D1D5DB; border-radius: 10px; }


        /* BUBBLES */
        .ai-message { display: flex; gap: 16px; max-width: 80%; animation: slideUp 0.3s ease; }
        .msg-avatar { width: 32px; height: 32px; background: var(--brand-light); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: var(--brand-primary); flex-shrink: 0; font-size: 14px; }
        .ai-bubble { background: white; border: 1px solid var(--border); border-radius: 4px 16px 16px 16px; padding: 16px 20px; box-shadow: 0 1px 3px rgba(0,0,0,0.04); position: relative; }
       
        .user-message { align-self: flex-end; max-width: 80%; animation: slideUp 0.3s ease; }
        .user-bubble { background: var(--brand-primary); color: white; border-radius: 16px 4px 16px 16px; padding: 16px 20px; box-shadow: 0 4px 12px rgba(29,158,117,0.15); }


        @keyframes slideUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }


        .msg-text { font-size: 15px; line-height: 1.6; }
        .chat-sources { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 12px; color: var(--text-muted); font-size: 12px; }
        .source-chip { display: inline-flex; padding: 4px 9px; border: 1px solid var(--border); border-radius: 999px; color: var(--brand-primary); background: var(--brand-light); text-decoration: none; font-size: 12px; }
        .msg-time { font-size: 10px; color: var(--text-muted); margin-top: 8px; }
        .user-bubble .msg-time { color: rgba(255,255,255,0.7); text-align: right; }


        .quick-replies { margin-left: 48px; display: flex; flex-wrap: wrap; gap: 8px; margin-top: -12px; }
        .chip { background: white; border: 1px solid var(--border); color: var(--text-secondary); padding: 8px 16px; border-radius: 99px; font-size: 13px; font-weight: 500; cursor: pointer; transition: 0.2s; }
        .chip:hover { border-color: var(--brand-primary); color: var(--brand-primary); background: var(--brand-light); }


        .input-bar { background: var(--bg-sidebar); border-top: 1px solid var(--border); display: flex; flex-direction: column; align-items: center; padding: 20px 32px; gap: 12px; }
        .disclaimer-text { font-size: 11px; color: var(--text-muted); text-align: center; font-weight: 500; opacity: 0.8; }
        .input-container { width: 100%; max-width: 800px; display: flex; align-items: flex-end; gap: 12px; position: relative; }
        .text-input-wrap { flex: 1; min-height: 54px; max-height: 200px; background: var(--bg-chat); border: 1.5px solid var(--border); border-radius: 20px; display: flex; align-items: center; padding: 12px 20px; transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); box-shadow: 0 2px 6px rgba(0,0,0,0.02); }
        .text-input-wrap:focus-within { border-color: var(--brand-primary); background: white; box-shadow: 0 8px 24px rgba(29,158,117,0.12); transform: translateY(-1px); }
        #chatInput { flex: 1; border: none; background: transparent; outline: none; font-size: 16px; color: var(--text-primary); resize: none; line-height: 1.5; font-family: inherit; max-height: 180px; overflow-y: auto; }
        #chatInput::-webkit-scrollbar { width: 4px; }
        #chatInput::-webkit-scrollbar-thumb { background: var(--border); border-radius: 10px; }
        .btn-send { width: 48px; height: 48px; background: var(--brand-primary); border: none; border-radius: 16px; color: white; cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; box-shadow: 0 4px 12px rgba(29,158,117,0.2); }
        .btn-send:hover { background: #065F46; transform: scale(1.05) rotate(-5deg); box-shadow: 0 6px 16px rgba(29,158,117,0.3); }
        .btn-send:active { transform: scale(0.95); }
        .btn-send:disabled { background: var(--border); color: var(--text-muted); cursor: not-allowed; transform: none; box-shadow: none; }


        .empty-state { text-align: center; margin: auto; max-width: 600px; padding: 40px; animation: fadeIn 0.5s ease; }
        @keyframes fadeIn { from { opacity: 0; } to { opacity: 1; } }


        .suggest-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 16px; margin-top: 32px; }
        .suggest-card { background: white; border: 1px solid var(--border); border-radius: 16px; padding: 20px; text-align: left; cursor: pointer; transition: 0.2s; }
        .suggest-card:hover { border-color: var(--brand-primary); transform: translateY(-3px); box-shadow: 0 8px 20px rgba(0,0,0,0.05); }
        .suggest-icon { font-size: 24px; color: var(--brand-primary); margin-bottom: 12px; }
        .suggest-txt { font-size: 15px; font-weight: 700; color: var(--text-primary); }
        .suggest-sub { font-size: 13px; color: var(--text-muted); margin-top: 4px; }


        /* Mobile sidebar toggle button */
        .mob-chat-toggle {
            display: none;
            width: 36px; height: 36px;
            border: none;
            background: rgba(29,158,117,0.12);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--brand-primary);
            font-size: 1rem;
            cursor: pointer;
            align-items: center;
            justify-content: center;
            transition: background 0.2s;
        }
        .mob-chat-toggle:hover { background: var(--brand-light); }


        /* Mobile sidebar overlay */
        .sidebar-overlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.5);
            z-index: 8000;
            backdrop-filter: blur(4px);
        }
        .sidebar-overlay.open { display: block; }


        @media (max-width: 800px) {
            body { height: auto; overflow: auto; }
            .app-shell { height: calc(100svh - 62px); overflow: hidden; }


            /* Sidebar becomes slide-over drawer */
            .sidebar {
                position: fixed !important;
                top: 0; left: -100%;
                width: min(280px, 85vw);
                height: 100%;
                z-index: 9000;
                transition: left 0.3s cubic-bezier(0.4,0,0.2,1);
                box-shadow: 4px 0 24px rgba(0,0,0,0.4);
                display: flex !important;
            }
            .sidebar.mob-open { left: 0; }
            .mob-chat-toggle { display: flex; }


            /* Layout tightening */
            .message-viewport { padding: 14px 12px; gap: 14px; }
            .chat-header { height: 56px; padding: 0 14px; }
            .input-bar { padding: 10px 12px 14px; gap: 8px; }
            .text-input-wrap { min-height: 46px; padding: 10px 14px; border-radius: 14px; }
            #chatInput { font-size: 15px; }
            .btn-send { width: 42px; height: 42px; border-radius: 12px; font-size: 18px; }


            /* Bubbles: wider, smaller padding */
            .ai-message, .user-message { max-width: 92%; }
            .ai-bubble { padding: 12px 14px; }
            .user-bubble { padding: 12px 14px; }
            .msg-text { font-size: 14px; line-height: 1.55; }


            /* Chips */
            .quick-replies { margin-left: 0; gap: 6px; margin-top: 8px; }
            .chip { font-size: 12px; padding: 6px 12px; }


            /* Suggest grid */
            .suggest-grid { grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
            .suggest-card { padding: 14px 12px; border-radius: 12px; }
            .suggest-txt { font-size: 13px; }
            .suggest-icon { font-size: 20px; margin-bottom: 8px; }
            .empty-state { padding: 20px 14px; }
            .disclaimer-text { font-size: 10px; }
        }
        @media (max-width: 400px) {
            .suggest-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>


    <?php include 'includes/navbar.php'; ?>


    <!-- Mobile sidebar overlay -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>


    <div class="app-shell">
        <aside class="sidebar">
            <div class="sidebar-header">
                <button class="btn-new-chat" id="btnNewChat">
                    <i class="ti ti-plus"></i> <?= $currentLang === 'bn' ? 'নতুন কথোপকথন' : 'New Conversation' ?>
                </button>
            </div>
            <div class="chat-list" id="chatList">
                <div class="chat-item active" data-id="main">
                    <div class="chat-icon"><i class="ti ti-message-code"></i></div>
                    <div class="chat-info">
                        <div class="chat-title"><?= $currentLang === 'bn' ? 'সাধারণ সহকারী' : 'General Assistant' ?></div>
                        <div class="chat-meta"><?= $currentLang === 'bn' ? 'অনলাইন · এখন সক্রিয়' : 'Online · Active now' ?></div>
                    </div>
                </div>
                <div class="chat-item" data-id="points">
                    <div class="chat-icon"><i class="ti ti-history"></i></div>
                    <div class="chat-info">
                        <div class="chat-title">Point Calculation Help</div>
                        <div class="chat-meta">2 days ago</div>
                    </div>
                </div>
                <div class="chat-item" data-id="pickup">
                    <div class="chat-icon"><i class="ti ti-truck"></i></div>
                    <div class="chat-info">
                        <div class="chat-title">Pickup Schedule Update</div>
                        <div class="chat-meta">1 week ago</div>
                    </div>
                </div>
            </div>
        </aside>


        <main class="main-chat">
            <header class="chat-header">
                <div class="ai-info">
                    <!-- Mobile: toggle sidebar button -->
                    <button class="mob-chat-toggle" id="mobSidebarToggle" title="Chat history" aria-label="Open chat history">
                        <i class="ti ti-messages"></i>
                    </button>
                    <div class="ai-avatar"><span class="eco-icon eco-chat" aria-hidden="true"></span></div>
                    <div>
                        <div style="font-weight:700; color:var(--text-primary);" id="chatTitle">EcoBot</div>
                        <div style="font-size:11px; color:var(--text-muted);" id="chatSubtitle"><?= $currentLang === 'bn' ? 'নিরাপদ · দ্বিভাষিক সহকারী' : 'Secure · Bilingual Assistant' ?></div>
                    </div>
                </div>
                <div class="status-pill">
                    <div class="status-dot"></div>
                    <span>Online</span>
                </div>
            </header>


            <div class="message-viewport" id="messageArea">
                <!-- Content Injected -->
            </div>


            <footer class="input-bar">
                <div class="input-container">
                    <div class="text-input-wrap">
                        <textarea id="chatInput" rows="1" placeholder="<?= $currentLang === 'bn' ? 'EcoBot-কে মেসেজ দিন...' : 'Message EcoBot...' ?>" autocomplete="off"></textarea>
                    </div>
                    <button class="btn-send" id="sendBtn" disabled><i class="ti ti-send"></i></button>
                </div>
                <div class="disclaimer-text">
                    <?= $currentLang === 'bn'
                        ? 'AI-এর উত্তরে ভুল থাকতে পারে। Gemini চালু থাকলে মেসেজ Google-এ প্রক্রিয়া হবে। পাসওয়ার্ড, OTP, NID বা পেমেন্টের তথ্য দেবেন না।'
                        : 'AI answers can be wrong. When Gemini is enabled, messages are processed by Google. Do not share passwords, OTPs, NID, or payment details.' ?>
                </div>
            </footer>
        </main>
    </div>


    <script>
        const messageArea = document.getElementById('messageArea');
        const chatInput = document.getElementById('chatInput');
        const sendBtn = document.getElementById('sendBtn');
        const chatList = document.getElementById('chatList');
        const btnNewChat = document.getElementById('btnNewChat');
        const chatTitle = document.getElementById('chatTitle');
        const assistantUiText = <?= json_encode($currentLang === 'bn' ? ['thinking' => 'ভাবছি...', 'localFallback' => 'AI এখন অনুপলব্ধ। সংরক্ষিত সহায়ক উত্তর দেখানো হচ্ছে।', 'networkError' => 'সহকারীর সাথে সংযোগ করা যায়নি।'] : ['thinking' => 'Thinking...', 'localFallback' => 'AI is unavailable. Showing a saved help response.', 'networkError' => 'Could not connect to the assistant.'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;


        const userName = "<?= $userName ?>";
        const userPts = "<?= number_format($userPts) ?>";


        // Conversation starters; subsequent answers come from the server.
        const msgAiGreeting = "<?= $currentLang === 'bn' ? 'হ্যালো' : 'Hello' ?> " + userName + "! <?= $currentLang === 'bn' ? 'আমি আপনাকে কীভাবে সাহায্য করতে পারি?' : 'How can I help you today?' ?>";
        const lblSchedule = "<?= $lang['schedule_pickup'] ?? 'Schedule a Pickup' ?>";
        const lblPoints = "<?= $currentLang === 'bn' ? 'পয়েন্ট চেক করুন' : 'Check Points' ?>";


        const conversations = {
            main: {
                title: "<?= $currentLang === 'bn' ? 'সাধারণ সহকারী' : 'General Assistant' ?>",
                messages: [
                    { type: 'ai', text: msgAiGreeting, quickReplies: [lblSchedule, lblPoints] }
                ]
            },
            points: {
                title: "Point Calculation Help",
                messages: [
                    { type: 'user', text: "How are my points calculated?" },
                    { type: 'ai', text: "Paper earns 15 pts/kg and metal earns 30 pts/kg. Plastic bottle rewards are confirmed from a collection photo: 5 points per transparent bottle and 3 per colored bottle." }
                ]
            },
            pickup: {
                title: "Pickup Schedule Update",
                messages: [
                    { type: 'user', text: "Is my pickup confirmed for tomorrow?" },
                    { type: 'ai', text: "Yes! Your pickup (Request #842) is scheduled for tomorrow between 10 AM and 2 PM. Our agent will call you 30 minutes before arrival." }
                ]
            }
        };


        let currentConvId = 'main';


        function loadConversation(id) {
            if (isLoading && id !== currentConvId) return;
            currentConvId = id;
            const storedMessages = conversations[id]?.messages || [];
            conversationHistory = storedMessages.filter(msg => msg.type === 'user' || msg.type === 'ai').map(msg => ({ role: msg.type === 'user' ? 'user' : 'assistant', content: msg.text || '' })).slice(-8);
            messageArea.innerHTML = '';
           
            // UI Update
            document.querySelectorAll('.chat-item').forEach(i => i.classList.remove('active'));
            const activeItem = document.querySelector(`.chat-item[data-id="${id}"]`);
            if (activeItem) {
                activeItem.classList.add('active');
                chatTitle.innerText = activeItem.querySelector('.chat-title').innerText;
            }


            if (id === 'new') {
                renderEmptyState();
                return;
            }


            const conv = conversations[id];
            if (conv) {
                conv.messages.forEach(msg => {
                    if (msg.type === 'user') appendUserMessage(msg.text, false);
                    else appendAiMessage(msg, false);
                });
            }
            scrollToBottom();
        }


        function renderEmptyState() {
            messageArea.innerHTML = `
                <div class="empty-state">
                    <div style="width:64px; height:64px; background:var(--brand-light); border-radius:20px; display:flex; align-items:center; justify-content:center; color:var(--brand-primary); font-size:32px; margin:0 auto 24px;">
                        <i class="ti ti-leaf"></i>
                    </div>
                    <h2 style="font-size:24px; font-weight:800; color:var(--text-primary);"><?= $currentLang === 'bn' ? 'নতুন কথোপকথন' : 'New Conversation' ?></h2>
                    <p style="font-size:15px; color:var(--text-secondary); margin-top:8px;"><?= $currentLang === 'bn' ? 'রিসাইক্লিং সম্পর্কে যেকোনো কিছু জিজ্ঞাসা করুন।' : 'Ask me anything about your recycling journey.' ?></p>
                   
                    <div class="suggest-grid">
                        <div class="suggest-card" onclick="handleSuggestion('Schedule a Pickup')">
                            <i class="ti ti-truck suggest-icon"></i>
                            <div class="suggest-txt">Schedule a Pickup</div>
                        </div>
                        <div class="suggest-card" onclick="handleSuggestion('Check Points')">
                            <i class="ti ti-star suggest-icon"></i>
                            <div class="suggest-txt">Check Points</div>
                        </div>
                        <div class="suggest-card" onclick="handleSuggestion('Impact Stats')">
                            <i class="ti ti-chart-bar suggest-icon"></i>
                            <div class="suggest-txt">Impact Stats</div>
                        </div>
                        <div class="suggest-card" onclick="handleSuggestion('Recycling Guide')">
                            <i class="ti ti-book suggest-icon"></i>
                            <div class="suggest-txt">Recycling Guide</div>
                        </div>
                    </div>
                </div>
            `;
        }


        function appendUserMessage(text, save = true) {
            const html = `
                <div class="user-message">
                    <div class="user-bubble">
                        <div class="msg-text">${text}</div>
                        <div class="msg-time">${new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</div>
                    </div>
                </div>
            `;
            messageArea.insertAdjacentHTML('beforeend', html);
            if (save && conversations[currentConvId]) {
                conversations[currentConvId].messages.push({ type: 'user', text });
            }
            scrollToBottom();
        }


        function appendAiMessage(msg, save = true) {
            let text = escapeHtml(msg.text || '');
            // Simple markdown-like bold handling
            text = text.replace(/\*\*(.*?)\*\*/g, '<strong>$1</strong>');
            text = text.replace(/\n/g, '<br>');


            let content = `<div class="msg-text">${text}</div>`;
            if (Array.isArray(msg.sources) && msg.sources.length) {
                const links = msg.sources.slice(0, 5).map(source => {
                    const title = escapeHtml(source.title || 'Source');
                    if (!source.url) return `<span class="source-chip">${title}</span>`;
                    try {
                        const url = new URL(source.url);
                        if (url.protocol !== 'https:') return '';
                        return `<a class="source-chip" href="${escapeHtml(url.href)}" target="_blank" rel="noopener noreferrer">${title}</a>`;
                    } catch (_) { return ''; }
                }).filter(Boolean);
                if (links.length) content += `<div class="chat-sources"><span>Sources:</span> ${links.join(' ')}</div>`;
            }
            if (msg.bullets) content += `<ul style="margin-top:12px; padding-left:18px;">${msg.bullets.map(b => `<li style="margin-bottom:6px;">${b}</li>`).join('')}</ul>`;
           
            if (msg.isPickup) {
                content += `
                    <a href="dashboard.php" class="chip" style="display:inline-flex; align-items:center; gap:8px; margin-top:12px; text-decoration:none; background:var(--brand-light); color:var(--brand-primary); border-color:var(--brand-border);">
                        <i class="ti ti-layout-dashboard"></i> View in Dashboard
                    </a>
                `;
            }


            const html = `
                <div style="display:flex; flex-direction:column; gap:12px;">
                    <div class="ai-message">
                        <div class="msg-avatar"><span class="eco-icon eco-chat" aria-hidden="true"></span></div>
                        <div class="ai-bubble">
                            ${content}
                            ${msg.isFallback ? '<div class="msg-time">' + assistantUiText.localFallback + '</div>' : ''}
                            <div class="msg-time">${new Date().toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})}</div>
                        </div>
                    </div>
                    ${msg.quickReplies ? `
                        <div class="quick-replies">
                            ${msg.quickReplies.map(r => `<div class="chip" onclick="handleQuickReply('${r}')">${r}</div>`).join('')}
                        </div>
                    ` : ''}
                </div>
            `;
            messageArea.insertAdjacentHTML('beforeend', html);
            if (save && conversations[currentConvId] && !msg.isTyping) {
                conversations[currentConvId].messages.push({ type: 'ai', text: msg.text, bullets: msg.bullets, quickReplies: msg.quickReplies, sources: msg.sources, isFallback: msg.isFallback });
            }
            scrollToBottom();
        }


        let conversationHistory = [];
        let isLoading = false;


        // Auto-expand textarea
        chatInput.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight) + 'px';
            sendBtn.disabled = !this.value.trim();
        });


        // Handle Enter key
        chatInput.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                sendMessage();
            }
        });


        async function sendMessage(suggestionText) {
            const text = suggestionText || chatInput.value.trim();
            if (!text || isLoading) return;


            isLoading = true;
            sendBtn.disabled = true;


            if (currentConvId === 'new') {
                const id = 'conv_' + Date.now();
                currentConvId = id;
                conversations[id] = { title: text, messages: [] };
                const item = document.createElement('div');
                item.className = 'chat-item';
                item.dataset.id = id;
                item.innerHTML = `
                    <div class="chat-icon"><i class="ti ti-message"></i></div>
                    <div class="chat-info">
                        <div class="chat-title">${escapeHtml(text)}</div>
                        <div class="chat-meta">Just now</div>
                    </div>
                `;
                item.onclick = () => loadConversation(id);
                chatList.prepend(item);
                loadConversation(id);
            }


            appendUserMessage(text);
            if (!suggestionText) {
                chatInput.value = '';
                chatInput.style.height = 'auto';
            }


            // Show typing indicator
            const typingMsg = { type: 'ai', text: assistantUiText.thinking, isTyping: true };
            appendAiMessage(typingMsg);
            const typingBubble = messageArea.lastElementChild;


            try {
                const res = await fetch('chatbot_api.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        message: text,
                        session_id: currentConvId,
                        assistant_mode: currentConvId === 'main' || currentConvId.startsWith('conv_') ? 'general' : 'platform',
                        history: conversationHistory.length > 0 ? conversationHistory : undefined
                    })
                });


                if (!res.ok) throw new Error('Network response was not ok');
                const data = await res.json();


                // Remove "Thinking..."
                if (typingBubble) typingBubble.remove();


                const reply = data.reply || "Sorry, I didn't get that.";
                const isPickup = data.action && data.action.type === 'pickup_scheduled';
                const suggestions = data.suggestions || [];


                appendAiMessage({ text: reply, isPickup: isPickup, quickReplies: suggestions, sources: data.sources || [], isFallback: data.source === 'local_fallback' });


                // Update history for the session
                conversationHistory.push({ role: 'user', content: text });
                conversationHistory.push({ role: 'assistant', content: reply });





            } catch (err) {
                console.error(err);
                if (typingBubble) typingBubble.remove();
                appendAiMessage({ text: assistantUiText.networkError });
            } finally {
                isLoading = false;
                sendBtn.disabled = false;
                chatInput.focus();
                scrollToBottom();
            }
        }


        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }


        function handleQuickReply(text) { sendMessage(text); }
        function handleSuggestion(text) { messageArea.innerHTML = ''; sendMessage(text); }
        function scrollToBottom() { messageArea.scrollTop = messageArea.scrollHeight; }


        // Sidebar Actions
        document.querySelectorAll('.chat-item').forEach(item => {
            item.onclick = () => loadConversation(item.dataset.id);
        });


        btnNewChat.onclick = () => loadConversation('new');


        chatInput.oninput = () => { sendBtn.disabled = !chatInput.value.trim(); };
        chatInput.onkeydown = (e) => { if (e.key === 'Enter' && !sendBtn.disabled) sendMessage(); };
        sendBtn.onclick = sendMessage;


        // Initialize
        loadConversation('main');


        // Mobile sidebar drawer
        const mobToggle  = document.getElementById('mobSidebarToggle');
        const sidebarEl  = document.querySelector('.sidebar');
        const overlayEl  = document.getElementById('sidebarOverlay');
        function openSidebar()  { sidebarEl.classList.add('mob-open'); overlayEl.classList.add('open'); document.body.style.overflow='hidden'; }
        function closeSidebar() { sidebarEl.classList.remove('mob-open'); overlayEl.classList.remove('open'); document.body.style.overflow=''; }
        if (mobToggle) mobToggle.addEventListener('click', openSidebar);
        if (overlayEl) overlayEl.addEventListener('click', closeSidebar);
        // Also close when a chat item is clicked on mobile
        document.querySelectorAll('.chat-item').forEach(item => { item.addEventListener('click', () => { if(window.innerWidth<=800) closeSidebar(); }); });
        if (btnNewChat) btnNewChat.addEventListener('click', () => { if(window.innerWidth<=800) closeSidebar(); });
    </script>
</body>
</html>



