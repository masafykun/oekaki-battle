// Canvas is rendered at a fixed internal resolution so every client paints
// identical coordinates regardless of their on-screen size.
const CANVAS_W = 800;
const CANVAS_H = 560;

export function room(config) {
    return {
        // --- identity / config ---
        code: config.code,
        me: config.playerId,            // my player id, or null if just a spectator
        turnSeconds: config.turnSeconds,
        routes: config.routes,
        csrf: config.csrf,

        // --- live state ---
        state: config.initialState,
        word: null,                     // secret word, only set when I am the drawer
        messages: [],
        chatInput: '',
        joinName: '',
        timeLeft: 0,
        connected: false,

        // --- canvas internals ---
        ctx: null,
        drawing: false,
        color: '#1f2937',
        brush: 6,
        buffer: [],
        flushTimer: null,
        _timer: null,
        palette: ['#1f2937', '#ef4444', '#f97316', '#eab308', '#22c55e', '#3b82f6', '#a855f7', '#ec4899', '#ffffff'],
        brushes: [3, 6, 12, 22],

        // --- derived ---
        get amMember() { return !!this.me; },
        get waiting() { return this.state.status === 'waiting'; },
        get playing() { return this.state.status === 'playing'; },
        get finished() { return this.state.status === 'finished'; },
        get isDrawer() { return this.amMember && this.state.current_drawer_id === this.me; },
        get isHost() { return this.amMember && this.state.host_player_id === this.me; },
        get meGuessed() {
            const p = this.state.players.find(p => p.id === this.me);
            return p ? p.has_guessed : false;
        },
        get canChat() { return this.amMember && this.playing && !this.isDrawer && !this.meGuessed; },
        get drawerName() {
            const d = this.state.players.find(p => p.id === this.state.current_drawer_id);
            return d ? d.name : '—';
        },
        get sortedPlayers() {
            return [...this.state.players].sort((a, b) => b.score - a.score);
        },

        // --- lifecycle ---
        init() {
            if (this.amMember) {
                this.setupCanvas();
                this.subscribe();
            }
            this.applyTimer();
            if (this.isDrawer) this.fetchWord();
        },

        subscribe() {
            const ch = window.Echo.channel('room.' + this.code);
            ch.subscribed(() => { this.connected = true; });
            ch.listen('.room.updated', (e) => this.onRoomUpdated(e));
            ch.listen('.canvas.updated', (e) => this.onCanvas(e));
            ch.listen('.chat.posted', (e) => this.onChat(e));
        },

        onRoomUpdated(e) {
            const prevSeq = this.state.turn_seq;
            this.state = e.state;
            this.applyTimer();
            if (e.state.turn_seq !== prevSeq) {
                // New turn: reset board + word.
                this.clearCanvas();
                this.word = null;
                if (this.isDrawer) this.fetchWord();
            }
        },

        onChat(e) {
            this.messages.push(e.message);
            if (this.messages.length > 200) this.messages.shift();
            this.$nextTick(() => this.scrollChat());
        },

        onCanvas(e) {
            if (e.type === 'clear') this.clearCanvas();
            else if (e.type === 'stroke') this.paint(e.points, e.color, e.width);
        },

        // --- timer (client-driven, server-validated) ---
        applyTimer() {
            clearInterval(this._timer);
            if (!this.state.turn_ends_at) { this.timeLeft = 0; return; }
            const end = new Date(this.state.turn_ends_at).getTime();
            const tick = () => {
                this.timeLeft = Math.max(0, Math.round((end - Date.now()) / 1000));
                if (this.timeLeft <= 0) {
                    clearInterval(this._timer);
                    // Drawer (host as fallback) asks the server to advance.
                    if (this.isDrawer || this.isHost) this.reportTimeout();
                }
            };
            tick();
            this._timer = setInterval(tick, 250);
        },

        reportTimeout() {
            this.post(this.routes.timeout, { turn_seq: this.state.turn_seq });
        },

        // --- canvas ---
        setupCanvas() {
            const canvas = this.$refs.canvas;
            canvas.width = CANVAS_W;
            canvas.height = CANVAS_H;
            this.ctx = canvas.getContext('2d');
            this.clearCanvas();
        },

        clearCanvas() {
            if (!this.ctx) return;
            this.ctx.fillStyle = '#ffffff';
            this.ctx.fillRect(0, 0, CANVAS_W, CANVAS_H);
        },

        paint(points, color, width) {
            if (!this.ctx || !points || points.length === 0) return;
            this.ctx.strokeStyle = color || '#1f2937';
            this.ctx.lineWidth = width || 6;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.beginPath();
            this.ctx.moveTo(points[0][0], points[0][1]);
            for (let i = 1; i < points.length; i++) {
                this.ctx.lineTo(points[i][0], points[i][1]);
            }
            this.ctx.stroke();
        },

        pos(e) {
            const r = this.$refs.canvas.getBoundingClientRect();
            const src = e.touches ? e.touches[0] : e;
            return [
                Math.round((src.clientX - r.left) / r.width * CANVAS_W),
                Math.round((src.clientY - r.top) / r.height * CANVAS_H),
            ];
        },

        startStroke(e) {
            if (!this.isDrawer || !this.playing) return;
            e.preventDefault();
            this.drawing = true;
            this.buffer = [this.pos(e)];
        },

        moveStroke(e) {
            if (!this.drawing) return;
            e.preventDefault();
            const p = this.pos(e);
            const prev = this.buffer[this.buffer.length - 1];
            if (prev) this.paint([prev, p], this.color, this.brush);
            this.buffer.push(p);
            if (!this.flushTimer) this.flushTimer = setTimeout(() => this.flush(), 60);
        },

        endStroke() {
            if (!this.drawing) return;
            this.drawing = false;
            this.flush();
        },

        flush() {
            clearTimeout(this.flushTimer);
            this.flushTimer = null;
            if (this.buffer.length < 2) return;
            const points = this.buffer;
            this.buffer = [points[points.length - 1]]; // keep last point for continuity
            this.post(this.routes.draw, {
                type: 'stroke',
                points,
                color: this.color,
                width: this.brush,
            });
        },

        clearBoard() {
            if (!this.isDrawer) return;
            this.clearCanvas();
            this.post(this.routes.draw, { type: 'clear' });
        },

        // --- actions ---
        async fetchWord() {
            try {
                const r = await fetch(this.routes.word, { headers: { Accept: 'application/json' } });
                if (r.ok) this.word = (await r.json()).word;
            } catch (_) { /* ignore */ }
        },

        startGame() { this.post(this.routes.start); },
        restart() { this.post(this.routes.restart); },

        sendChat() {
            const text = this.chatInput.trim();
            if (text === '') return;
            this.chatInput = '';
            this.post(this.routes.guess, { text });
        },

        async post(url, body) {
            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': this.csrf,
                        'X-Socket-Id': window.Echo?.socketId() ?? '',
                    },
                    body: JSON.stringify(body || {}),
                });
                if (!res.ok && res.status === 422) {
                    const j = await res.json().catch(() => null);
                    if (j?.message) this.messages.push({ kind: 'system', text: '⚠ ' + j.message });
                }
            } catch (_) { /* ignore */ }
        },

        scrollChat() {
            const el = this.$refs.chat;
            if (el) el.scrollTop = el.scrollHeight;
        },

        prettyTime() {
            const m = Math.floor(this.timeLeft / 60);
            const s = this.timeLeft % 60;
            return m + ':' + String(s).padStart(2, '0');
        },
    };
}
