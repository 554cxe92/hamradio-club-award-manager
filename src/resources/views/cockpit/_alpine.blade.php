{{-- Shared Alpine.js cockpit() function for phone and tablet views --}}
<script>
function cockpit() {
    const ALL_BANDS = @json($allBands);
    const ALL_MODES = @json($allModes);

    // Pre-built clean events array for Alpine (passed from controller)
    const EVENTS = @json($eventsJs);

    // Mode → RST type mapping
    const DB_MODES  = ['FT8','FT4','JT65','JT9','JS8','WSPR','MSK144','Q65','FST4'];
    const RST_MODES = ['CW','RTTY','PSK31','PSK63','OLIVIA','CONTESTIA','HELL','MFSK','THOR','SSTV','PACKET','AMTOR','PACTOR','AX25','JT6M'];

    function rstType(mode) {
        if (!mode) return 'rs';
        const m = mode.toUpperCase();
        if (DB_MODES.includes(m))  return 'db';
        if (RST_MODES.includes(m)) return 'rst';
        return 'rs';
    }
    function rstDefault(mode) {
        const t = rstType(mode);
        if (t === 'db')  return '-10';
        if (t === 'rst') return '599';
        return '59';
    }

    return {
        // Session state
        activeSession:  @json($activeSession),
        events:         EVENTS,
        selectedEvent:  null,
        selectedBand:   null,
        availableBands: [],
        availableModes: [],
        showBandMode:   false,

        // QSO form
        qso: { call: '', rst_sent: '', rst_rcvd: '', gridsquare: '' },
        qsoSaving:  false,
        qsoFlash:   false,
        qsoError:   null,
        gpsGridsquare: '',
        operatorName: null,
        suggestions: [],

        // QSO inline editing
        editingQsoId: null,
        editForm: { call: '', rst_sent: '', rst_rcvd: '' },
        editSaving: false,

        // History
        recentQsos:     @json($recentQsos),
        sessionQsoCount: @json($sessionQsoCount),

        // Timer
        elapsed: '',
        _timerInterval: null,

        // RST helpers exposed to template
        get rstLabel() {
            const t = rstType(this.activeSession?.mode);
            if (t === 'db') return 'SNR';
            return 'RST';
        },
        get rstPlaceholder() {
            return rstDefault(this.activeSession?.mode);
        },

        init() {
            this.startTimer();
            this.requestGpsGridsquare();
        },

        // ── GPS → Maidenhead Locator ──────────────────────────────────────
        requestGpsGridsquare() {
            if (!navigator.geolocation) return;
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    this.gpsGridsquare = this.latLonToGrid(pos.coords.latitude, pos.coords.longitude);
                    if (!this.qso.gridsquare) {
                        this.qso.gridsquare = this.gpsGridsquare;
                    }
                },
                () => { /* permission denied or error — keep default placeholder */ }
            );
        },

        latLonToGrid(lat, lon) {
            lon += 180;
            lat += 90;
            const f1 = String.fromCharCode(65 + Math.floor(lon / 20));
            const f2 = String.fromCharCode(65 + Math.floor(lat / 10));
            const n1 = Math.floor((lon % 20) / 2);
            const n2 = Math.floor(lat % 10);
            const s1 = String.fromCharCode(65 + Math.floor(((lon % 2) * 12)));
            const s2 = String.fromCharCode(65 + Math.floor(((lat % 1) * 24)));
            return f1 + f2 + n1 + n2 + s1 + s2;
        },

        get gridsquarePlaceholder() {
            return this.gpsGridsquare || 'JN47';
        },

        // ── Timer ──────────────────────────────────────────────────────────
        startTimer() {
            if (this._timerInterval) clearInterval(this._timerInterval);
            if (!this.activeSession) { this.elapsed = ''; return; }

            const started = new Date(this.activeSession.started_at).getTime();
            const tick = () => {
                const diff = Math.floor((Date.now() - started) / 1000);
                const h = String(Math.floor(diff / 3600)).padStart(2, '0');
                const m = String(Math.floor((diff % 3600) / 60)).padStart(2, '0');
                const s = String(diff % 60).padStart(2, '0');
                this.elapsed = `${h}:${m}:${s}`;
            };
            tick();
            this._timerInterval = setInterval(tick, 1000);
        },

        // ── Event / Band / Mode selection ──────────────────────────────────
        selectEvent(idx) {
            const ev = this.events[idx];
            if (!ev) return;
            this.selectedEvent = ev;
            this.selectedBand  = null;
            this.availableModes = [];
            const allowedMap   = ev.allowedModes || {};
            const keys         = Array.isArray(allowedMap) ? [] : Object.keys(allowedMap);
            this.availableBands = keys.length > 0 ? ALL_BANDS.filter(b => keys.includes(b)) : ALL_BANDS;
            this.showBandMode  = true;
        },

        onBandChange(band) {
            this.selectedBand = band;
            const allowedMap  = this.selectedEvent.allowedModes || {};
            const allowed     = Array.isArray(allowedMap) ? null : allowedMap[band];
            this.availableModes = (allowed && allowed.length > 0)
                ? ALL_MODES.filter(m => allowed.includes(m))
                : ALL_MODES;
        },

        cancelSelect() {
            this.showBandMode  = false;
            this.selectedEvent = null;
            this.selectedBand  = null;
        },

        // ── QSO Logging ────────────────────────────────────────────────────
        async saveQso() {
            if (!this.qso.call.trim() || !this.activeSession) return;
            this.qsoSaving = true;
            this.qsoError  = null;

            try {
                const response = await fetch('{{ route("dashboard.session.qso.store") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        event_id: this.activeSession.event_id,
                        call:     this.qso.call.trim().toUpperCase(),
                        band:     this.activeSession.band,
                        mode:     this.activeSession.mode,
                        rst_sent: this.qso.rst_sent || rstDefault(this.activeSession?.mode),
                        rst_rcvd: this.qso.rst_rcvd || rstDefault(this.activeSession?.mode),
                        gridsquare: this.qso.gridsquare || '',
                    })
                });

                const data = await response.json();

                if (response.ok) {
                    this.recentQsos.unshift({
                        id:       data.qso.id,
                        call:     data.qso.call,
                        band:     data.qso.band,
                        mode:     data.qso.mode,
                        rst_sent: data.qso.rst_sent,
                        rst_rcvd: data.qso.rst_rcvd,
                        time:     new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', hour12: false }),
                    });
                    this.sessionQsoCount++;

                    this.qso.call     = '';
                    this.qso.rst_sent = '';
                    this.qso.rst_rcvd = '';
                    this.qso.gridsquare = '';
                    this.operatorName = null;
                    this.suggestions = [];

                    this.qsoFlash = true;
                    setTimeout(() => this.qsoFlash = false, 600);

                    if (navigator.vibrate) navigator.vibrate(50);

                    this.$nextTick(() => {
                        const el = document.getElementById('cockpit-call-input');
                        if (el) el.focus();
                    });
                } else {
                    this.qsoError = data.message || 'Error saving QSO';
                }
            } catch (e) {
                this.qsoError = 'Network error — check your connection';
            } finally {
                this.qsoSaving = false;
            }
        },

        // ── Fetch operator name from QRZ API ─────────────────────────────────
        async fetchOperatorName() {
            if (!this.activeSession || !this.qso.call.trim()) {
                this.operatorName = null;
                this.suggestions = [];
                return;
            }

            // Only fetch if we have a complete callsign (at least 3 characters)
            if (this.qso.call.length < 3) {
                this.operatorName = null;
                this.suggestions = [];
                return;
            }

            try {
                const response = await fetch('{{ route("dashboard.session.qrz.lookup") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        event_id: this.activeSession.event_id,
                        call: this.qso.call.trim().toUpperCase(),
                    })
                });

                const data = await response.json();

                if (response.ok) {
                    this.operatorName = data.name || null;
                    this.suggestions = [];
                } else {
                    this.operatorName = null;
                }
            } catch (e) {
                this.operatorName = null;
            }
        },

        // ── Fetch callsign suggestions from QRZ API ─────────────────────────
        async fetchSuggestions() {
            if (!this.activeSession || !this.qso.call.trim()) {
                this.suggestions = [];
                return;
            }

            // Only fetch suggestions if we have at least 2 characters
            if (this.qso.call.length < 2) {
                this.suggestions = [];
                return;
            }

            try {
                const response = await fetch('{{ route("dashboard.session.qrz.search") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        event_id: this.activeSession.event_id,
                        call: this.qso.call.trim().toUpperCase(),
                    })
                });

                const data = await response.json();

                if (response.ok) {
                    this.suggestions = data.suggestions || [];
                } else {
                    this.suggestions = [];
                }
            } catch (e) {
                this.suggestions = [];
            }
        },

        // ── Select a suggestion ──────────────────────────────────────────────
        selectSuggestion(callsign) {
            this.qso.call = callsign;
            this.operatorName = null;
            this.suggestions = [];
        },

        // ── QSO Inline Editing ────────────────────────────────────────────
        startEdit(r) {
            this.editingQsoId = r.id;
            this.editForm = { call: r.call, rst_sent: r.rst_sent, rst_rcvd: r.rst_rcvd };
        },

        cancelEdit() {
            this.editingQsoId = null;
        },

        async saveEdit() {
            if (!this.editForm.call.trim()) return;
            this.editSaving = true;

            try {
                const url = '{{ route("dashboard.session.qso.update", ":id") }}'.replace(':id', this.editingQsoId);
                const response = await fetch(url, {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        call:     this.editForm.call.trim().toUpperCase(),
                        rst_sent: this.editForm.rst_sent || rstDefault(this.activeSession?.mode),
                        rst_rcvd: this.editForm.rst_rcvd || rstDefault(this.activeSession?.mode),
                    })
                });

                const data = await response.json();
                if (response.ok) {
                    const idx = this.recentQsos.findIndex(q => q.id === this.editingQsoId);
                    if (idx !== -1) {
                        this.recentQsos[idx].call     = data.qso.call;
                        this.recentQsos[idx].rst_sent = data.qso.rst_sent;
                        this.recentQsos[idx].rst_rcvd = data.qso.rst_rcvd;
                    }
                    this.editingQsoId = null;
                } else {
                    this.qsoError = data.message || 'Error updating QSO';
                }
            } catch (e) {
                this.qsoError = 'Network error — check your connection';
            } finally {
                this.editSaving = false;
            }
        },
    };
}
</script>
