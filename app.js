// app.js

// --- Seletores e Funções Utilitárias ---
const qs = (s) => document.querySelector(s);
const qsa = (s) => document.querySelectorAll(s);
const el = (tag, cls) => Object.assign(document.createElement(tag), { className: cls });

// Estado global da aplicação
const state = {
  me: null,
  channels: [],
  currentChannel: null,
  lastMessageId: 0,
  isWindowFocused: true,
};

// --- Comunicação com a API ---
const API = async (method, body) => {
  const url = `api.php?m=${method}`;
  const options = {
    method: body ? 'POST' : 'GET',
    headers: body instanceof FormData ? {} : { 'Content-Type': 'application/json' },
    body: body instanceof FormData ? body : (body ? JSON.stringify(body) : undefined),
  };
  try {
    const res = await fetch(url, options);
    if (!res.ok) throw new Error(`HTTP error! status: ${res.status}`);
    return await res.json();
  } catch (error) {
    console.error(`API call failed for method '${method}':`, error);
    return { ok: false, error: 'Falha na comunicação com o servidor.' };
  }
};

// --- Aplicação Principal ---
const App = {
  async init() {
    this.bindGlobalListeners();

    // Lógica para obter o nome do usuário sem login
    let username = localStorage.getItem('nexus_username');
    if (!username) {
        username = prompt('Digite seu nome de usuário para entrar no chat:', 'Visitante');
        if (!username || !username.trim()) {
            // Gera um nome aleatório se o usuário cancelar ou deixar em branco
            username = 'Anônimo-' + Math.floor(Math.random() * 1000);
        }
        localStorage.setItem('nexus_username', username);
    }
    
    // Autentica no backend sem senha
    const userResponse = await API('get_or_create_user', { name: username });

    if (userResponse.ok) {
        state.me = userResponse.user;
        this.start(); // Inicia a aplicação principal do chat
    } else {
        alert('Não foi possível iniciar o chat. Por favor, recarregue a página.');
        console.error('Falha ao obter ou criar usuário:', userResponse.error);
    }
  },

  start() {
    this.loadTheme();
    this.loadChannels();
    this.bindUI();
    setInterval(this.pollNewMessages, 2500);
  },

  bindGlobalListeners() {
    window.onfocus = () => { state.isWindowFocused = true; document.title = 'Nexus Chat'; };
    window.onblur = () => { state.isWindowFocused = false; };
  },

  bindUI() {
    qs('#toggle-theme').onclick = this.toggleTheme;
    // O botão de logout não é mais necessário
    qs('#add-channel').onclick = this.createChannel;
    qs('#send').onclick = this.sendMessage;
    qs('#message').onkeydown = e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); this.sendMessage(); } };
    qs('#search').oninput = e => this.loadHistory(e.target.value.trim());
    qs('#pins-open').onclick = this.showPins;
    this.bindComposer();
  },

  loadTheme() {
    if (localStorage.theme === 'light') {
      document.documentElement.classList.add('light');
    }
  },
  
  toggleTheme() {
    document.documentElement.classList.toggle('light');
    localStorage.theme = document.documentElement.classList.contains('light') ? 'light' : 'dark';
  },

  async loadChannels() {
    const res = await API('channels');
    if (!res.ok) return;
    state.channels = res.channels;
    const ul = qs('#text-channels');
    ul.innerHTML = '';
    res.channels.filter(c => !c.is_dm).forEach(c => {
      const li = el('li');
      li.textContent = c.name;
      li.onclick = () => this.openChannel(c.id, c.name);
      ul.append(li);
    });
    if (res.channels.length > 0 && !state.currentChannel) {
      this.openChannel(res.channels[0].id, res.channels[0].name);
    }
  },

  async createChannel() {
    const name = prompt('Nome do novo canal:');
    if (name && name.trim()) {
      await API('newChannel', { name: name.trim() });
      this.loadChannels();
    }
  },
  
  async openChannel(id, name) {
    state.currentChannel = id;
    state.lastMessageId = 0;
    qs('#channel-title').textContent = `# ${name}`;
    qs('#messages').innerHTML = '';
    qsa('#text-channels li').forEach(li => li.classList.toggle('active', li.textContent === name));
    this.loadHistory();
  },

  async loadHistory(query = '') {
    if (!state.currentChannel) return;
    const q = query ? `&q=${encodeURIComponent(query)}` : '';
    const res = await API(`history&cid=${state.currentChannel}&after=0${q}`);
    if (!res.ok) return;
    qs('#messages').innerHTML = '';
    state.lastMessageId = 0;
    res.items.forEach(m => this.renderMessage(m));
    this.scrollToBottom();
  },

  renderMessage(m) {
    const tpl = qs('#msg-template').content.cloneNode(true);
    const msgEl = tpl.querySelector('.msg');
    msgEl.dataset.id = m.id;
    tpl.querySelector('.avatar').src = `https://api.dicebear.com/9.x/initials/svg?seed=${encodeURIComponent(m.author)}`;
    tpl.querySelector('.author').textContent = m.author;
    tpl.querySelector('.time').textContent = new Date(m.created_at * 1000).toLocaleString();
    tpl.querySelector('.content').innerHTML = (m.content || '').replace(/@(\w+)/g, '<span class="mention">@$1</span>');
    if (m.attachment) {
      const a = el('a');
      a.href = m.attachment;
      a.target = '_blank';
      a.textContent = '📎 Ver Anexo';
      tpl.querySelector('.attachments').append(a);
    }
    const rxContainer = tpl.querySelector('.reactions');
    (m.reactions || []).forEach(r => {
      const btn = el('button');
      btn.textContent = `${r.emoji} ${r.c}`;
      rxContainer.append(btn);
    });
    this.bindMessageActions(tpl, m);
    qs('#messages').append(tpl);
    state.lastMessageId = Math.max(state.lastMessageId, m.id);
  },

  bindMessageActions(tpl, msg) {
    // Ações só são habilitadas para o autor da mensagem
    if (msg.author === state.me.name) {
        tpl.querySelector('[data-act="edit"]').onclick = () => {
          const newContent = prompt('Editar mensagem:', msg.content || '');
          if (newContent !== null) API('edit', { id: msg.id, content: newContent }).then(() => this.loadHistory());
        };
        tpl.querySelector('[data-act="del"]').onclick = () => {
          if (confirm('Tem certeza que deseja excluir esta mensagem?')) {
            API('del', { id: msg.id }).then(() => qs(`.msg[data-id="${msg.id}"]`)?.remove());
          }
        };
    } else {
        tpl.querySelector('[data-act="edit"]').remove();
        tpl.querySelector('[data-act="del"]').remove();
    }
    
    tpl.querySelector('[data-act="react"]').onclick = () => API('react', { message_id: msg.id, emoji: '👍' }).then(() => this.pollNewMessages(true));
    tpl.querySelector('[data-act="pin"]').onclick = () => API('pin', { channel_id: state.currentChannel, message_id: msg.id });
  },

  bindComposer() {
    const input = qs('#message');
    const panel = qs('#emoji-panel');
    const emojis = '😀😁😂🤣😅😊😍😘🤔🙃😴😎🤩🥳😭😡👍👎🙏🔥✨💯🎉❤️🧡💛💚💙💜'.split('');
    emojis.forEach(e => {
      const btn = el('button');
      btn.textContent = e;
      btn.onclick = () => { input.value += e; panel.hidden = true; input.focus(); };
      panel.append(btn);
    });
    qs('#emoji-btn').onclick = () => panel.hidden = !panel.hidden;
  },

  async sendMessage() {
    const input = qs('#message');
    const fileInput = qs('#file-input');
    const text = input.value.trim();
    const file = fileInput.files[0];
    if (!text && !file) return;

    const fd = new FormData();
    fd.append('channel_id', state.currentChannel);
    fd.append('content', text);
    if (file) fd.append('file', file);
    
    const res = await API('send', fd);
    if (res.ok) {
      input.value = '';
      fileInput.value = '';
      this.pollNewMessages(true);
    }
  },

  pollNewMessages: async (forceRender = false) => {
    if (!state.currentChannel) return;
    const res = await API(`history&cid=${state.currentChannel}&after=${state.lastMessageId}`);
    if (!res.ok || res.items.length === 0) return;
    
    const shouldScroll = forceRender || (qs('#messages').scrollTop + qs('#messages').clientHeight >= qs('#messages').scrollHeight - 50);
    
    res.items.forEach(m => App.renderMessage(m));
    
    if (shouldScroll) App.scrollToBottom();
    
    if (!state.isWindowFocused && res.items.length > 0) {
      document.title = '(!) Nexus Chat';
    }
  },

  async showPins() {
    if (!state.currentChannel) return;
    const res = await API(`pins&cid=${state.currentChannel}`);
    if (!res.ok) return alert('Erro ao buscar mensagens fixadas.');
    const messageList = res.items.length ? res.items.map(i => `• ${i.author}: ${i.content}`).join('\n') : 'Nenhuma mensagem fixada neste canal.';
    alert('Mensagens Fixadas:\n\n' + messageList);
  },

  scrollToBottom() {
    const box = qs('#messages');
    if (box) box.scrollTop = box.scrollHeight;
  }
};

document.addEventListener('DOMContentLoaded', () => App.init());