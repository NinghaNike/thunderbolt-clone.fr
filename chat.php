<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
<title>Chatway - Thunderbolt Carriers</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>
    /* Reset for the iframe */
    body { margin: 0; padding: 0; font-family: 'Poppins', sans-serif; background: transparent; overflow: hidden; pointer-events: none; }

    /* Only the popup is clickable */
    #chat-popup { pointer-events: auto; }

    /* --- The Popup Window --- */
    #chat-popup {
        position: absolute;
        bottom: 90px;
        right: 20px;
        width: 350px;
        height: 500px;
        background: #ffffff;
        border-radius: 20px;
        box-shadow: 0 10px 30px rgba(0,0,0,0.15);
        overflow: hidden;
        display: flex;
        flex-direction: column;
        transform: translateY(0);
        z-index: 99;
        transition: width 0.4s ease, height 0.4s ease, bottom 0.4s ease, right 0.4s ease;
    }

    /* --- THE LARGE FLOATING STATE (desktop) --- */
    #chat-popup.fullscreen {
        position: fixed;
        bottom: 20px !important;
        right: 20px !important;
        width: 90vw !important;
        max-width: 800px !important;
        height: 90vh !important;
        max-height: 800px !important;
        top: auto !important;
        left: auto !important;
        transform: none !important;
        border-radius: 20px !important;
        z-index: 9999 !important;
    }

    /* Header */
    .chat-header {
        background: linear-gradient(135deg, #0043FF 0%, #0066FF 100%);
        padding: 20px;
        color: #fff;
        flex-shrink: 0;
        display: flex;
        flex-direction: column;
    }
    .chat-header-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; width: 100%; }
    .chat-logo { width: 40px; height: 40px; border-radius: 50%; background: #fff; object-fit: contain; padding: 4px; }
    .chat-header-actions { display: flex; gap: 15px; cursor: pointer; color: #fff; }
    .chat-header-actions svg:hover { opacity: 0.8; }
    .chat-header-title { font-size: 22px; font-weight: 600; line-height: 1.3; display: flex; align-items: center; gap: 8px; }
    .wave { font-size: 24px; }

    /* Swap icons based on state */
    .icon-collapse { display: none; }
    #chat-popup.fullscreen .icon-expand { display: none; }
    #chat-popup.fullscreen .icon-collapse { display: block; }

    /* Body */
    .chat-body { padding: 20px; background: #F4F7FA; flex-grow: 1; overflow-y: auto; display: flex; flex-direction: column; }
    .chat-message-card { background: #fff; padding: 20px; border-radius: 16px; box-shadow: 0 4px 10px rgba(0,0,0,0.05); margin-bottom: 15px; }
    .chat-message-top { display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; }
    .chat-brand-logo { width: 45px; height: 45px; border-radius: 50%; object-fit: contain; border: 1px solid #eee; }
    .chat-online-badge { background: #E6F4EA; color: #1E8E3E; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 20px; display: flex; align-items: center; gap: 5px; }
    .chat-online-badge .dot { width: 6px; height: 6px; background: #1E8E3E; border-radius: 50%; }
    .chat-text { font-size: 15px; color: #333; margin-bottom: 15px; }
    .chat-start-btn { width: 100%; display: flex; justify-content: space-between; align-items: center; background: #0056FF; color: #fff; border: none; padding: 12px 20px; border-radius: 8px; font-size: 15px; font-weight: 500; cursor: pointer; transition: background 0.3s; }
    .chat-start-btn:hover { background: #0043FF; }

    /* Chat Messages */
    #chat-messages { display: none; flex-direction: column; gap: 15px; }
    .message { max-width: 85%; padding: 12px 16px; border-radius: 12px; font-size: 14px; line-height: 1.5; word-wrap: break-word; }
    .message.bot { background: #fff; color: #333; align-self: flex-start; border-bottom-left-radius: 2px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); }
    .message.user { background: #0056FF; color: #fff; align-self: flex-end; border-bottom-right-radius: 2px; }
    .typing-indicator { font-size: 12px; color: #999; font-style: italic; margin-bottom: 5px; display: none; }

    /* Input Area */
    .chat-input-area { display: none; padding: 15px; background: #fff; border-top: 1px solid #eee; gap: 10px; align-items: center; }
    .chat-input-area input { flex-grow: 1; border: 1px solid #ddd; border-radius: 20px; padding: 10px 15px; font-family: 'Poppins', sans-serif; font-size: 14px; outline: none; }
    .chat-input-area input:focus { border-color: #0056FF; }
    .chat-input-area button { background: #0056FF; color: #fff; border: none; width: 40px; height: 40px; border-radius: 50%; cursor: pointer; display: flex; justify-content: center; align-items: center; transition: background 0.3s; }
    .chat-input-area button:hover { background: #0043FF; }

    /* Footer */
    .chat-footer { text-align: center; padding: 15px; font-size: 12px; color: #999; background: #fff; display: flex; justify-content: center; align-items: center; gap: 5px; flex-shrink: 0; border-top: 1px solid #eee; }
    .chat-footer strong { color: #0056FF; font-weight: 700; display: flex; align-items: center; gap: 4px; }

    /* Mobile Sizing */
    @media (max-width: 767px) {
        #chat-popup { width: calc(100vw - 30px); right: 15px; bottom: 80px; height: 70vh; }
        .chat-header-title { font-size: 20px; }
        #chat-popup.fullscreen { position: fixed !important; top: 0 !important; left: 0 !important; right: 0 !important; bottom: 0 !important; width: 100vw !important; max-width: 100vw !important; height: 100vh !important; height: 100dvh !important; max-height: none !important; border-radius: 0 !important; z-index: 9999 !important; }
        #chat-popup.fullscreen .chat-header { padding-top: calc(20px + env(safe-area-inset-top, 0px)); }
        #chat-popup.fullscreen .chat-footer { padding-bottom: calc(15px + env(safe-area-inset-bottom, 0px)); }
    }
</style>
</head>
<body>

<!-- The Popup -->
<div id="chat-popup">
    <div class="chat-header">
        <div class="chat-header-top">
            <img src="https://thunderboltcarriers.com/wp-content/uploads/2026/08/cropped-Designer-192x192.png" alt="Logo" class="chat-logo">
            <div class="chat-header-actions">
                <svg class="icon-expand" onclick="toggleFullscreen()" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <title>Agrandir</title>
                    <polyline points="15 3 21 3 21 9"></polyline>
                    <polyline points="9 21 3 21 3 15"></polyline>
                    <line x1="21" y1="3" x2="14" y2="10"></line>
                    <line x1="3" y1="21" x2="10" y2="14"></line>
                </svg>
                <svg class="icon-collapse" onclick="toggleFullscreen()" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <title>Réduire</title>
                    <polyline points="4 14 10 14 10 20"></polyline>
                    <polyline points="20 10 14 10 14 4"></polyline>
                    <line x1="14" y1="10" x2="21" y2="3"></line>
                    <line x1="3" y1="21" x2="10" y2="14"></line>
                </svg>
                <svg onclick="closeChat()" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="cursor:pointer;">
                    <title>Fermer</title>
                    <line x1="18" y1="6" x2="6" y2="18"></line>
                    <line x1="6" y1="6" x2="18" y2="18"></line>
                </svg>
            </div>
        </div>
        <div class="chat-header-title">
            <span class="wave">👋</span> Notre équipe est là pour vous
        </div>
    </div>

    <div class="chat-body" id="chat-body">
        <div class="chat-message-card" id="start-card">
            <div class="chat-message-top">
                <img src="https://thunderboltcarriers.com/wp-content/uploads/2026/08/cropped-Designer-192x192.png" alt="Logo" class="chat-brand-logo">
                <span class="chat-online-badge"><span class="dot"></span> EN LIGNE</span>
            </div>
            <p class="chat-text">Bonjour, comment pouvons-nous vous aider ?</p>
            <button class="chat-start-btn" onclick="startChat()">
                Démarrer une nouvelle conversation
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
            </button>
        </div>

        <div id="chat-messages"></div>
        <div class="typing-indicator" id="typing-indicator">L'assistant écrit...</div>
    </div>

    <div class="chat-input-area" id="chat-input-area">
        <input type="text" id="chat-input" placeholder="Écrivez votre message..." onkeypress="handleKeyPress(event)">
        <button onclick="sendMessage()">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
        </button>
    </div>

    <div class="chat-footer">
        Propulsé par <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg> <strong>chatway</strong>
    </div>
</div>

<script>
    // 1. Close the widget
    function closeChat() {
        if (window.parent && window.parent !== window) {
            window.parent.postMessage({ action: 'closeChatWidget' }, '*');
        } else {
            document.getElementById('chat-popup').style.display = 'none';
            document.body.style.display = 'none';
        }
    }

    // 2. Toggle fullscreen
    function toggleFullscreen() {
        var popup = document.getElementById('chat-popup');
        popup.classList.toggle('fullscreen');
        if (window.parent && window.parent !== window) {
            window.parent.postMessage({
                action: 'toggleChatFullscreen',
                fullscreen: popup.classList.contains('fullscreen')
            }, '*');
        }
    }

    // 3. Start Chat
    function startChat() {
        document.getElementById('start-card').style.display = 'none';
        document.getElementById('chat-messages').style.display = 'flex';
        document.getElementById('chat-input-area').style.display = 'flex';
        
        // Initial Bot message
        addMessage("Bonjour et bienvenue chez Thunderbolt Carriers ! 📦 Comment puis-je vous aider aujourd'hui ? Je peux vous renseigner sur nos services, le suivi de colis ou les demandes de devis.", 'bot');
    }

    // 4. Handle Enter Key
    function handleKeyPress(e) {
        if (e.key === 'Enter') {
            sendMessage();
        }
    }

    // 5. Send Message
    function sendMessage() {
        var input = document.getElementById('chat-input');
        var text = input.value.trim();
        if (text === '') return;

        // Add user message
        addMessage(text, 'user');
        input.value = '';

        // Show typing indicator
        var indicator = document.getElementById('typing-indicator');
        indicator.style.display = 'block';
        scrollToBottom();

        // Simulate AI thinking delay
        setTimeout(function() {
            indicator.style.display = 'none';
            var response = getAIResponse(text);
            addMessage(response, 'bot');
        }, 1200);
    }

    // 6. Add Message to UI
    function addMessage(text, sender) {
        var messagesContainer = document.getElementById('chat-messages');
        var msgDiv = document.createElement('div');
        msgDiv.className = 'message ' + sender;
        msgDiv.innerHTML = text;
        messagesContainer.appendChild(msgDiv);
        scrollToBottom();
    }

    // 7. Scroll to bottom
    function scrollToBottom() {
        var chatBody = document.getElementById('chat-body');
        chatBody.scrollTop = chatBody.scrollHeight;
    }

    // =========================================================
    // 8. THE AI BRAIN (Updated to match your exact code logic)
    // =========================================================
    function getAIResponse(input) {
        var text = input.toLowerCase();

        // Greetings
        if (text.match(/\b(bonjour|salut|hello|hi|coucou)\b/)) {
            return "Bonjour ! Comment puis-je vous aider aujourd'hui ?";
        }

        // Pricing / Quote
        if (text.match(/\b(prix|coût|combien|tarif|price|cost|devis|quote)\b/)) {
            return "Les tarifs dépendent du poids, de la distance et du type de marchandise. Veuillez remplir le formulaire sur notre page <strong>À Propos</strong>. Une fois rempli, notre équipe va examiner votre demande et vous recevrez un <strong>email avec votre code QT- et le prix exact</strong>. Vous n'avez pas besoin de nous relancer, nous vous répondrons sous 24h.";
        }

        // Tracking (After Payment)
        if (text.match(/\b(suivre|suivi|colis|track|tracking|où est|numero|track id)\b/)) {
            return "Une fois que vous avez accepté le devis et effectué le paiement, notre administrateur confirmera votre expédition dans le système. Vous recevrez alors un <strong>second email contenant votre Numéro de Suivi (Track ID)</strong>. Allez sur la page <strong>Suivre un Colis</strong>, entrez ce numéro, et vous verrez le statut de vos marchandises en temps réel.";
        }

        // How to accept quote / Payment Process
        if (text.match(/\b(accepter|payer|paiement|comment faire|étape|prochaine)\b/)) {
            return "Pour accepter le devis, allez sur la page <strong>Suivre un Colis</strong> et entrez votre code <strong>QT-</strong>. Cliquez sur 'Accepter'. Ensuite, <strong>répondez simplement à l'email du devis</strong> pour demander les détails de paiement (Mobile Money, Virement, etc.). Dès que notre administrateur confirme la réception de votre paiement, vous recevrez votre Track ID par email.";
        }

        // Services / Options
        if (text.match(/\b(service|option|fragile|assurance|express|emballage|packaging|insurance)\b/)) {
            return "Sur la page À Propos, vous pouvez cocher des cases pour ajouter : <strong>Fragile</strong> (manipulation délicate), <strong>Livraison Express</strong> (prioritaire), <strong>Assurance</strong> (couvre la valeur de vos biens), et <strong>Emballage</strong> (nous préparons vos colis).";
        }

        // Contact
        if (text.match(/\b(contact|téléphone|email|mail|appeler|joindre|phone)\b/)) {
            return "Vous pouvez nous joindre par téléphone au <strong>+1 (442) 888-6223</strong> (Centre d'Assistance 24/7) ou par email à <strong>thunderboltcarriers@gmail.com</strong>. Nous sommes disponibles 24h/24 et 7j/7.";
        }

        // Location
        if (text.match(/\b(où|pays|zone|location|situé|livrez-vous)\b/)) {
            return "Nous opérons à l'échelle internationale. Nos zones de service incluent les USA, le Canada, le Royaume-Uni, l'Europe, l'Australie et l'Asie.";
        }

        // Fret Maritime
        if (text.match(/\b(maritime|bateau|mer|ocean|fcl|lcl|conteneur)\b/)) {
            return "Nous proposons du FCL (conteneur entier) pour les gros volumes et du LCL (groupage) pour les petits volumes. Les délais de transit sont en moyenne de 15 à 45 jours pour un transatlantique. Nous gérons également toutes les formalités douanières pour vous.";
        }

        // Default Fallback
        return "Je suis l'assistant virtuel de Thunderbolt Carriers et je suis spécialisé dans nos services d'expédition et de logistique. Pour une question spécifique, veuillez contacter notre équipe au <strong>+1 (442) 888-6223</strong> ou par email à <strong>thunderboltcarriers@gmail.com</strong>.";
    }
</script>

</body>
</html>