(function () {
    'use strict';

    const POLL_INTERVAL_MS = 7000;

    function pluginUrl(path) {
        return CFG_GLPI.root_doc + '/plugins/digisac/' + path;
    }

    function lastMessageId(container) {
        const bubbles = container.querySelectorAll('.digisac-message');
        if (bubbles.length === 0) {
            return 0;
        }
        return parseInt(bubbles[bubbles.length - 1].dataset.messageId || '0', 10);
    }

    function appendMessage(container, message) {
        const div = document.createElement('div');
        div.className = 'digisac-message digisac-message-' + message.direction;
        div.dataset.messageId = message.id;

        const content = document.createElement('div');
        content.className = 'digisac-message-content';
        content.textContent = message.content;

        const date = document.createElement('div');
        date.className = 'digisac-message-date';
        date.textContent = message.date;

        div.appendChild(content);
        div.appendChild(date);
        container.appendChild(div);
        container.scrollTop = container.scrollHeight;
    }

    function poll(root) {
        const ticketId = root.dataset.ticketId;
        const messagesEl = root.querySelector('.digisac-messages');
        const sinceId = lastMessageId(messagesEl);

        fetch(pluginUrl('ajax/conversation.php') + '?tickets_id=' + encodeURIComponent(ticketId) + '&since_id=' + sinceId, {
            credentials: 'same-origin',
        })
            .then((response) => response.json())
            .then((data) => {
                (data.messages || []).forEach((message) => appendMessage(messagesEl, message));
            })
            .catch(() => {
                // Silently ignore transient polling failures; next tick retries.
            });
    }

    function bindReplyForm(root) {
        const form = root.querySelector('.digisac-reply-form');
        if (!form) {
            return;
        }

        form.addEventListener('submit', function (event) {
            event.preventDefault();
            const textarea = form.querySelector('textarea[name="content"]');
            const content = textarea.value.trim();
            if (content === '') {
                return;
            }

            const formData = new FormData(form);
            formData.set('tickets_id', form.dataset.ticketId);

            fetch(pluginUrl('ajax/sendmessage.php'), {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
            })
                .then((response) => response.json())
                .then(() => {
                    textarea.value = '';
                    poll(root);
                });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.digisac-conversation').forEach(function (root) {
            bindReplyForm(root);
            setInterval(() => poll(root), POLL_INTERVAL_MS);
        });
    });
})();
