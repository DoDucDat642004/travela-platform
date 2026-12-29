(function () {
  const scriptEl = document.currentScript;
  function resolveApiBase() {
    if (typeof window.CHATBOT_API_BASE === "string" && window.CHATBOT_API_BASE.trim()) {
      return window.CHATBOT_API_BASE.trim().replace(/\/+$/, "");
    }
    if (scriptEl && scriptEl.dataset && scriptEl.dataset.apiBase) {
      return scriptEl.dataset.apiBase.trim().replace(/\/+$/, "");
    }
    if (scriptEl && scriptEl.src) {
      try {
        return new URL(scriptEl.src, window.location.href).origin;
      } catch {
        return window.location.origin;
      }
    }
    return window.location.origin;
  }

  const apiBase = resolveApiBase();

  const bootstrapIconsCSS = document.createElement("link");
  bootstrapIconsCSS.rel = "stylesheet";
  bootstrapIconsCSS.href = "https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.5/font/bootstrap-icons.css";
  document.head.appendChild(bootstrapIconsCSS);

  const chatbotStyle = document.createElement("style");
  chatbotStyle.textContent = `
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;600&display=swap');
#chatbot-toggle {
  position: fixed;
  bottom: 20px;
  right: 20px;
  background: #4f46e5;
  color: white;
  border-radius: 50%;
  width: 60px;
  height: 60px;
  font-size: 24px;
  border: none;
  cursor: pointer;
  box-shadow: 0 4px 20px rgba(0,0,0,0.25);
  transition: background 0.3s;
  display: flex;
  align-items: center;
  justify-content: center;
}
#chatbot-toggle:hover {
  background: #4338ca;
}
#chatbox {
  position: fixed;
  bottom: 100px;
  right: 20px;
  width: 340px;
  height: 460px;
  background: white;
  border-radius: 20px;
  box-shadow: 0 20px 40px rgba(0,0,0,0.15);
  display: none;
  flex-direction: column;
  font-family: 'Inter', sans-serif;
  transition: transform 0.3s ease, opacity 0.3s ease;
  transform: scale(0.95);
  opacity: 0;
  z-index: 9999;
}
#chatbox.show {
  display: flex;
  transform: scale(1);
  opacity: 1;
}
#chatbox-header {
  background: #4f46e5;
  color: white;
  padding: 12px 16px;
  font-weight: 600;
  display: flex;
  justify-content: space-between;
  align-items: center;
  border-top-left-radius: 20px;
  border-top-right-radius: 20px;
}
#chatbox-header button {
  background: transparent;
  color: white;
  border: none;
  font-size: 20px;
  cursor: pointer;
}
#messages {
  flex: 1;
  padding: 12px;
  overflow-y: auto;
  font-size: 14px;
  line-height: 1.5;
}
.message {
  margin: 6px 0;
  max-width: 80%;
  padding: 8px 12px;
  border-radius: 10px;
  clear: both;
  display: inline-block;
  white-space: pre-line;
  word-break: break-word;
}
.user-message {
  background: #e0e7ff;
  float: right;
  text-align: left;
}
.bot-message {
  background: #f3f4f6;
  float: left;
  text-align: left;
}
#input-box {
  display: flex;
  border-top: 1px solid #eee;
  padding: 10px;
}
#user-input {
  flex: 1;
  padding: 8px 10px;
  border: 1px solid #ddd;
  border-radius: 6px;
  font-size: 14px;
  outline: none;
}
#send-btn {
  background: #4f46e5;
  color: white;
  border: none;
  padding: 0 16px;
  margin-left: 8px;
  border-radius: 6px;
  cursor: pointer;
  transition: background 0.3s;
  display: flex;
  align-items: center;
  justify-content: center;
}
#send-btn i {
  font-size: 18px;
}
#send-btn:hover {
  background: #4338ca;
}`;
  document.head.appendChild(chatbotStyle);

  function appendMessage(container, roleClass, text) {
    const el = document.createElement("div");
    el.className = `message ${roleClass}`;
    el.textContent = text;
    container.appendChild(el);
    container.scrollTop = container.scrollHeight;
    return el;
  }

  function initWidget() {
    const wrapper = document.createElement("div");

    const toggle = document.createElement("button");
    toggle.id = "chatbot-toggle";
    toggle.type = "button";
    toggle.setAttribute("aria-label", "Mở trợ lý AI");
    const toggleIcon = document.createElement("i");
    toggleIcon.className = "bi bi-chat-dots-fill";
    toggle.appendChild(toggleIcon);

    const box = document.createElement("div");
    box.id = "chatbox";

    const header = document.createElement("div");
    header.id = "chatbox-header";
    const title = document.createElement("span");
    title.textContent = "Trợ lý AI";
    const close = document.createElement("button");
    close.id = "close-chatbox";
    close.type = "button";
    close.setAttribute("aria-label", "Đóng");
    const closeIcon = document.createElement("i");
    closeIcon.className = "bi bi-x-lg";
    close.appendChild(closeIcon);
    header.appendChild(title);
    header.appendChild(close);

    const messages = document.createElement("div");
    messages.id = "messages";

    const inputBox = document.createElement("div");
    inputBox.id = "input-box";
    const userInput = document.createElement("input");
    userInput.id = "user-input";
    userInput.maxLength = 2000;
    userInput.placeholder = "Gõ câu hỏi...";
    const sendBtn = document.createElement("button");
    sendBtn.id = "send-btn";
    sendBtn.type = "button";
    const sendIcon = document.createElement("i");
    sendIcon.className = "bi bi-send-fill";
    sendBtn.appendChild(sendIcon);
    inputBox.appendChild(userInput);
    inputBox.appendChild(sendBtn);

    box.appendChild(header);
    box.appendChild(messages);
    box.appendChild(inputBox);
    wrapper.appendChild(toggle);
    wrapper.appendChild(box);
    document.body.appendChild(wrapper);

    toggle.onclick = () => {
      box.classList.toggle("show");
      if (box.classList.contains("show") && !messages.dataset.greeted) {
        appendMessage(messages, "bot-message", "Xin chào! Tôi sẵn sàng giúp đỡ bạn.");
        messages.dataset.greeted = "true";
      }
    };

    close.onclick = () => box.classList.remove("show");
    sendBtn.onclick = sendMessage;
    userInput.addEventListener("keydown", (e) => {
      if (e.key === "Enter") sendMessage();
    });

    async function sendMessage() {
      const msgText = userInput.value.trim();
      if (!msgText) return;

      appendMessage(messages, "user-message", msgText);
      userInput.value = "";

      const loadingEl = appendMessage(messages, "bot-message", "Đang trả lời...");

      try {
        const res = await fetch(`${apiBase}/chat`, {
          method: "POST",
          headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ query: msgText }),
        });
        if (!res.ok) {
          throw new Error(`HTTP ${res.status}`);
        }
        const data = await res.json();
        const reply = typeof data?.response === "string" && data.response.trim()
          ? data.response
          : "Xin lỗi, hiện chưa có phản hồi phù hợp.";
        loadingEl.textContent = reply;
      } catch {
        loadingEl.textContent = "Lỗi kết nối máy chủ.";
      }

      messages.scrollTop = messages.scrollHeight;
    }
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initWidget);
  } else {
    initWidget();
  }
})();
