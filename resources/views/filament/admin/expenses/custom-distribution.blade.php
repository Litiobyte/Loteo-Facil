<div
    x-data="{
        open: false,
        mode: 'include',
        method: 'equal',
        search: '',
        marked: [],
        manual: {},
        members: @js($members),
        methods: @js($methods),
        editable: @js($editable),
        rowsState: @js(array_values($rows)),
        confirmed: @js(array_values($rows)),
        get amountRaw() {
            const v = this.$wire?.data?.amount ?? @js($amount ?? 0);
            if (v === null || v === undefined || v === '') return 0;
            const s = String(v).trim();
            if (s === '') return 0;
            // Chilean formatted: 1.234.567 or 1.234,56
            let n = s.replace(/\s/g,'');
            if (n.includes(',')) {
                n = n.replace(/\./g,'').replace(',', '.');
            } else {
                n = n.replace(/\./g,'');
            }
            const num = Number(n);
            return Number.isFinite(num) ? Math.round(num * 100) : 0; // cents
        },
        money(cents) {
            const sign = cents < 0 ? '-' : '';
            const abs = Math.abs(Math.round(cents));
            const whole = Math.floor(abs / 100);
            const dec = abs % 100;
            const formatted = whole.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            return sign + '$' + formatted + (dec ? ',' + String(dec).padStart(2,'0') : '');
        },
        moneyInput(cents) {
            const abs = Math.max(0, Math.round(cents));
            const whole = Math.floor(abs / 100);
            const dec = abs % 100;
            return window.ChileanNumberInput.format(whole.toString() + ',' + String(dec).padStart(2,'0'));
        },
        parseMoneyInput(str) {
            if (str === null || str === undefined) return 0;
            let n = String(str).trim().replace(/\s/g,'').replace(/\$/g,'');
            if (n === '') return 0;
            if (n.includes(',')) {
                n = n.replace(/\./g,'').replace(',', '.');
            } else if (n.includes('.')) {
                const parts = n.split('.');
                const isThousands = /^\d{1,3}(\.\d{3})+$/.test(n);
                if (isThousands) {
                    n = n.replace(/\./g,'');
                } else {
                    // decimal point (e.g. DB/toFixed value like 21739.13)
                    n = n;
                }
            }
            const num = Number(n);
            return Number.isFinite(num) ? Math.round(num * 100) : 0;
        },
        get filteredMembers() {
            const q = this.search.toLowerCase().trim();
            if (!q) return this.members;
            return this.members.filter(m => ((m.name||'') + ' ' + (m.rut||'')).toLowerCase().includes(q));
        },
        isMarked(id) { return this.marked.includes(Number(id)); },
        toggle(id, on) {
            id = Number(id);
            if (on && !this.isMarked(id)) this.marked.push(id);
            if (!on) this.marked = this.marked.filter(x => x !== id);
        },
        markAll(on) { this.marked = on ? this.members.map(m => Number(m.id)) : []; },
        setManual(id, val) {
            const key = String(Number(id));
            this.manual = { ...this.manual, [key]: val };
        },
        manualValue(id) {
            const key = String(Number(id));
            if (Object.prototype.hasOwnProperty.call(this.manual, key)) return this.manual[key];
            return null;
        },
        setMethod(m) {
            if (m === 'manual' && this.method !== 'manual') {
                this.manual = {};
            }
            this.method = m;
        },
        setMode(m) {
            if (this.mode === m) return;
            this.mode = m;
            const all = this.members.map(x => Number(x.id));
            this.marked = all.filter(id => !this.marked.includes(id));
        },
        chosen() {
            return this.members.filter(m => this.mode === 'include' ? this.isMarked(m.id) : !this.isMarked(m.id));
        },
        weight(m) {
            if (this.method === 'shares') return Number(m.shares || 0);
            if (this.method === 'area') return Number(m.area || 0);
            if (this.method === 'hectares') return Number(m.hectares || 0);
            return 1;
        },
        computeRowsFor(method, manualMap) {
            const list = this.chosen();
            const total = this.amountRaw;
            if (method === 'manual') {
                return list.map(m => {
                const key = String(Number(m.id));
                const source = manualMap ?? this.manual;
                return {...m, cents: this.parseMoneyInput((source[key] ?? source[Number(m.id)] ?? 0))};
            });
            }
            const weights = list.map(m => Math.max(0, this.weightFor(method, m)));
            const sum = weights.reduce((a,b)=>a+b,0);
            const rows = list.map((m,i) => {
                const exact = sum > 0 ? (total * weights[i]) / sum : 0;
                return {...m, cents: Math.floor(exact), fraction: exact - Math.floor(exact), _w: weights[i]};
            });
            let rem = total - rows.reduce((a,m)=>a+m.cents,0);
            if (rows.length && sum > 0) {
                const order = [...rows].sort((a,b)=>b.fraction-a.fraction||Number(a.id)-Number(b.id));
                for (let i=0; i<rem; i++) order[i % order.length].cents++;
            }
            return rows;
        },
        weightFor(method, m) {
            if (method === 'shares') return Number(m.shares || 0);
            if (method === 'area') return Number(m.area || 0);
            if (method === 'hectares') return Number(m.hectares || 0);
            return 1;
        },
        compute() {
            const list = this.chosen();
            const total = this.amountRaw;
            if (this.method === 'manual') {
                return list.map(m => {
                    const key = String(Number(m.id));
                    const has = Object.prototype.hasOwnProperty.call(this.manual, key);
                    return {...m, cents: has ? this.parseMoneyInput(this.manual[key]) : 0, _manualUnset: !has};
                });
            }
            const weights = list.map(m => Math.max(0, this.weight(m)));
            const sum = weights.reduce((a,b)=>a+b,0);
            const rows = list.map((m,i) => {
                const exact = sum > 0 ? (total * weights[i]) / sum : 0;
                return {...m, cents: Math.floor(exact), fraction: exact - Math.floor(exact), _w: weights[i]};
            });
            let rem = total - rows.reduce((a,m)=>a+m.cents,0);
            if (rows.length && sum > 0) {
                const order = [...rows].sort((a,b)=>b.fraction-a.fraction||Number(a.id)-Number(b.id));
                for (let i=0; i<rem; i++) order[i % order.length].cents++;
            }
            return rows;
        },
        get rows() { return this.compute(); },
        get assigned() { return this.rows.reduce((a,m)=>a+m.cents,0); },
        get diff() { return this.amountRaw - this.assigned; },
        get zeroRows() { return this.rows.filter(r => Math.floor(Math.abs(Number(r.cents) || 0) / 100) === 0); },
        get hasZeroRows() { return this.zeroRows.length > 0; },
        get valid() { return this.rows.length > 0 && this.amountRaw > 0 && this.diff === 0 && !this.hasZeroRows; },
        get statusText() {
            if (!this.rows.length) return 'Selecciona al menos un socio.';
            if (this.amountRaw <= 0) return 'Ingresa primero un monto positivo en el gasto.';
            if (this.diff > 0) return 'Falta asignar ' + this.money(this.diff) + '.';
            if (this.diff < 0) return 'El reparto excede el gasto en ' + this.money(Math.abs(this.diff)) + '.';
            if (this.hasZeroRows) return 'Hay socios incluidos con $0. Desmárcalos o exclúyelos: no se permiten distribuciones en $0.';
            return 'Distribución cuadrada. Lista para confirmar.';
        },
        detectMethod(rows) {
            const ids = rows.map(r => Number(r.propietario_id));
            if (!ids.length) return 'equal';
            const centsById = {};
            rows.forEach(r => { centsById[Number(r.propietario_id)] = this.parseMoneyInput(r.amount ?? 0); });
            const candidates = ['equal','hectares','shares','area'].filter(k => Object.prototype.hasOwnProperty.call(this.methods, k));
            for (const method of candidates) {
                // simulate with these rows selected
                const prevMarked = this.marked.slice(); const prevMode = this.mode;
                this.mode = 'include'; this.marked = ids.slice();
                const computed = this.computeRowsFor(method, {});
                this.marked = prevMarked; this.mode = prevMode;
                if (computed.length !== ids.length) continue;
                const ok = computed.every(r => (centsById[Number(r.id)] ?? null) === r.cents);
                if (ok) return method;
            }
            return 'manual';
        },
        openModal() {
            const current = Array.isArray(this.$wire?.data?.manual_distribution) ? this.$wire.data.manual_distribution : (this.confirmed || []);
            this.marked = current.length ? current.map(r => Number(r.propietario_id)) : this.members.map(m => Number(m.id));
            this.mode = 'include';
            this.manual = {};
            current.forEach(r => { this.manual[String(Number(r.propietario_id))] = this.moneyInput(this.parseMoneyInput(r.amount ?? 0)); });
            this.method = current.length ? this.detectMethod(current) : 'equal';
            if (!this.methods[this.method]) this.method = Object.keys(this.methods)[0] || 'equal';
            this.search = '';
            this.open = true;
            this.$nextTick(() => this.$refs.allocDialog?.showModal());
        },
        closeModal() { this.open = false; this.$refs.allocDialog?.close(); },
        confirm() {
            if (!this.valid) return;
            const payload = this.rows.map(r => ({ propietario_id: Number(r.id), amount: (r.cents/100).toFixed(2) }));
            this.confirmed = payload;
            this.$wire.set('data.manual_distribution', payload);
            this.closeModal();
        },
        clearDistribution() {
            this.confirmed = [];
            this.$wire.set('data.manual_distribution', []);
        },
        get confirmedCount() { return Array.isArray(this.confirmed) ? this.confirmed.length : 0; },
        get confirmedTotal() {
            const rows = Array.isArray(this.confirmed) ? this.confirmed : [];
            return rows.reduce((a,r)=>a + this.parseMoneyInput(r.amount ?? 0), 0);
        },
        get isConfirmedCurrent() {
            return this.confirmedCount > 0 && this.confirmedTotal === this.amountRaw && this.diffFromConfirmed === 0;
        },
        get diffFromConfirmed() { return this.amountRaw - this.confirmedTotal; },
        get balanceText() {
            const assigned = this.money(this.confirmedTotal);
            const expected = this.money(this.amountRaw);
            if (this.confirmedCount === 0) return 'Distribución personalizada pendiente: configura los socios y el reparto.';
            if (this.diffFromConfirmed === 0) return 'Suma asignada: ' + assigned + ' · Coincide con el gasto (' + expected + ').';
            if (this.diffFromConfirmed > 0) return 'Suma asignada: ' + assigned + ' · Faltan ' + this.money(this.diffFromConfirmed) + ' para igualar ' + expected + '.';
            return 'Suma asignada: ' + assigned + ' · Excede ' + expected + ' en ' + this.money(Math.abs(this.diffFromConfirmed)) + '.';
        },
        get balanceClass() {
            if (this.confirmedCount === 0) return 'ced-warn';
            return this.diffFromConfirmed === 0 ? 'ced-ok' : 'ced-warn';
        },
        methodLabel(key) { return this.methods[key] || key; },
        summaryMethod() {
            if (!this.confirmedCount) return '—';
            return this.methodLabel(this.method);
        },
        syncFromWire() {
            const current = Array.isArray(this.$wire?.data?.manual_distribution) ? this.$wire.data.manual_distribution : [];
            this.confirmed = current;
        },
        init() {
            this.syncFromWire();
            this.$watch('$wire.data.manual_distribution', () => this.syncFromWire());
            this.$watch('$wire.data.distribution_type', (v) => { if (v !== 'manual') { /* keep state */ } });
        }
    }"
    x-init="init()"
    class="ced"
>
    <div class="ced-card">
        <div class="ced-stats">
            <div class="ced-stat">
                <span class="ced-k">Socios incluidos</span>
                <strong class="ced-v" x-text="confirmedCount ? (confirmedCount + ' de ' + members.length) : 'Sin configurar'"></strong>
            </div>
            <div class="ced-stat">
                <span class="ced-k">Total asignado</span>
                <strong class="ced-v" x-text="confirmedCount ? money(confirmedTotal) : '—'"></strong>
            </div>
            <div class="ced-stat">
                <span class="ced-k">Estado</span>
                <strong class="ced-v" :class="confirmedCount === 0 ? 'ced-warn' : (diffFromConfirmed === 0 ? 'ced-ok' : 'ced-warn')"
                    x-text="confirmedCount === 0 ? 'Pendiente de configurar' : (diffFromConfirmed === 0 ? 'Configurada' : 'Monto modificado: revisar')"></strong>
            </div>
        </div>

        <p class="ced-hint">Usa el configurador para seleccionar socios y definir el criterio de reparto. Se guardará el reparto exacto por socio.</p>
        <div class="ced-balance" :class="balanceClass" role="status" aria-live="polite">
            <span class="ced-balance-label">Balance de distribución</span>
            <p class="ced-balance-text" x-text="balanceText"></p>
        </div>

        <div class="ced-actions" x-show="editable">
            <button type="button" class="ced-btn ced-btn-primary" x-on:click="openModal()">
                <span x-text="confirmedCount ? 'Editar distribución' : 'Configurar distribución'"></span>
            </button>
            <button type="button" class="ced-btn ced-btn-secondary" x-on:click="clearDistribution()" x-show="confirmedCount">Limpiar</button>
        </div>
    </div>

    <template x-if="confirmedCount">
        <details class="ced-details">
            <summary>
                <span>Ver reparto por socio</span>
                <span class="ced-muted" x-text="'(' + confirmedCount + ')'"></span>
            </summary>
            <div class="ced-list">
                <template x-for="row in confirmed" :key="row.propietario_id">
                    <div class="ced-list-row">
                        <span class="ced-list-name" x-text="(members.find(m => Number(m.id) === Number(row.propietario_id)) || {}).name || ('Socio #' + row.propietario_id)"></span>
                        <strong class="ced-list-amount" x-text="money(parseMoneyInput(row.amount))"></strong>
                    </div>
                </template>
            </div>
        </details>
    </template>

    <dialog x-ref="allocDialog" class="ced-dialog" x-on:close="open=false">
        <div class="ced-dialog-head">
            <div>
                <h3>Configurar distribución personalizada</h3>
                <p>Selecciona los socios activos y define el reparto.</p>
            </div>
            <button type="button" class="ced-x" x-on:click="closeModal()" aria-label="Cerrar">✕</button>
        </div>

        <div class="ced-dialog-body"><div class="ced-grid">
            <div class="ced-panel">
                <h4>1. Selección de socios</h4>
                <div class="ced-switch">
                    <button type="button" :class="mode==='include' ? 'is-active' : ''" x-on:click="setMode('include')">Incluir seleccionados</button>
                    <button type="button" :class="mode==='exclude' ? 'is-active' : ''" x-on:click="setMode('exclude')">Excluir seleccionados</button>
                </div>
                <p class="ced-hint" x-text="mode==='include' ? 'Los socios marcados participan del gasto.' : 'Los socios marcados quedan fuera del gasto.'"></p>
                <input type="search" class="ced-input" placeholder="Buscar por nombre o RUT" x-model="search" aria-label="Buscar socio">
                <div class="ced-tools">
                    <button type="button" x-on:click="markAll(true)">Seleccionar todos</button>
                    <button type="button" x-on:click="markAll(false)">Limpiar selección</button>
                </div>
                <div class="ced-scroll">
                    <table class="ced-table">
                        <thead><tr><th style="width:36px"></th><th>Socio / RUT</th><th class="ced-num" x-text="method==='hectares' ? 'Hectáreas' : (method==='area' ? 'Sup. eq. (ha)' : 'Acciones')"></th></tr></thead>
                        <tbody>
                                                        <template x-for="m in filteredMembers" :key="m.id">
                                <tr class="ced-row-selectable" x-on:click="if (! $event.target.closest('input,button,a,label,select,textarea')) toggle(m.id, !isMarked(m.id))">
                                    <td><input type="checkbox" :checked="isMarked(m.id)" x-on:change="toggle(m.id, $event.target.checked)" x-on:click.stop :aria-label="m.name"></td>
                                    <td><div x-text="m.name"></div><small class="ced-muted" x-text="m.rut || ''"></small></td>
                                    <td class="ced-num" x-text="(method==='hectares' ? Number(m.hectares||0) : (method==='area' ? Number(m.area||0)/10000 : Number(m.shares||0))).toLocaleString('es-CL', {maximumFractionDigits:4})"></td>
                                </tr>
                            </template></tbody>
                    </table>
                </div>
                <p class="ced-hint"><span x-text="chosen().length"></span> de <span x-text="members.length"></span> socios incluidos · <span x-text="members.length - chosen().length"></span> excluidos</p>
            </div>

            <div class="ced-panel ced-panel-right">
                <h4>2. Método de distribución</h4>
                <select class="ced-input" :value="method" x-on:change="setMethod($event.target.value)" aria-label="Método de distribución">
                    <template x-for="(label, key) in methods" :key="key">
                        <option :value="key" x-text="label"></option>
                    </template>
                </select>
                <p class="ced-hint" x-text="({
                    equal:'Mismo monto por socio incluido.',
                    shares:'Reparto según las acciones vigentes de los incluidos.',
                    area:'Reparto según la superficie equivalente de los incluidos.',
                    hectares:'Reparto según las hectáreas de los incluidos.',
                    manual:'Ingresa el monto exacto de cada socio.'
                })[method] || ''"></p>

                <div class="ced-totals">
                    <div><span>Monto del gasto</span><strong x-text="money(amountRaw)"></strong></div>
                    <div><span>Total asignado</span><strong x-text="money(assigned)"></strong></div>
                    <div><span>Diferencia pendiente</span><strong :class="diff===0 ? 'ced-ok':'ced-warn'" x-text="money(diff)"></strong></div>
                </div>

                <div class="ced-preview-head">
                    <h4>3. Vista previa del reparto</h4>
                    <span class="ced-muted" x-text="rows.length + ' de ' + members.length + ' socios incluidos'"></span>
                </div>
                <div class="ced-scroll ced-scroll-preview">
                    <table class="ced-table">
                        <thead><tr><th>Socio</th><th class="ced-num">Monto a cobrar</th></tr></thead>
                        <tbody>
                            <template x-if="!rows.length">
                                <tr><td colspan="2" class="ced-muted">No hay socios incluidos.</td></tr>
                            </template>
                            <template x-for="r in rows" :key="r.id">
                                <tr>
                                    <td>
                                        <div x-text="r.name"></div>
                                        <small class="ced-muted" x-show="method==='shares'" x-text="Number(r.shares||0).toLocaleString('es-CL',{maximumFractionDigits:4}) + ' acciones'"></small>
                                        <small class="ced-muted" x-show="method==='area'" x-text="(Number(r.area||0)/10000).toLocaleString('es-CL',{maximumFractionDigits:4}) + ' ha eq.'"></small>
                                        <small class="ced-muted" x-show="method==='hectares'" x-text="Number(r.hectares||0).toLocaleString('es-CL',{maximumFractionDigits:4}) + ' ha'"></small>
                                    </td>
                                    <td class="ced-num">
                                        <template x-if="method==='manual'">
                                            <input {{ new \Illuminate\View\ComponentAttributeBag(\App\Filament\Forms\ChileanNumberInput::editorAttributes(2)) }}
                                                type="text" class="ced-input ced-input-money"
                                                 :value="manualValue(r.id) ?? moneyInput(r.cents)"
                                                x-on:input="setManual(r.id, $event.target.value)"
                                                x-on:change="setManual(r.id, $event.target.value)"
                                                :aria-label="'Monto de ' + r.name">
                                        </template>
                                        <template x-if="method!=='manual'">
                                            <span x-text="money(r.cents)"></span>
                                        </template>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
                <p class="ced-hint" :class="valid ? 'ced-ok':'ced-warn'" x-text="statusText"></p>
            </div>
        </div>
        </div>

        <div class="ced-dialog-foot">
            <span class="ced-muted">La suma debe coincidir con el monto del gasto.</span>
            <div class="ced-actions">
                <button type="button" class="ced-btn ced-btn-secondary" x-on:click="closeModal()">Cancelar</button>
                <button type="button" class="ced-btn ced-btn-primary" :disabled="!valid" x-on:click="confirm()">Confirmar distribución</button>
            </div>
        </div>
    </dialog>

    <style>
        .ced{display:grid;grid-template-columns:minmax(0,1fr);width:100%;max-width:100%;min-width:0;box-sizing:border-box;overflow:hidden;
            --ced-surface: var(--lf-surface, #fff);
            --ced-surface-subtle: var(--lf-surface-subtle, #f7f7f8);
            --ced-border: var(--lf-border, #e4e4e7);
            --ced-text: var(--lf-text, #18181b);
            --ced-muted: var(--lf-text-muted, #71717a);
            --ced-primary: #16803d;
            --ced-primary-hover: #166534;
            --ced-primary-text: #fff;
            --ced-warn: #b45309;
            --ced-ok: #15803d;
            color: var(--ced-text);
        }
        .ced > *{min-width:0;max-width:100%}
        .ced-card{display:grid;gap:12px;padding:14px;border:1px solid var(--ced-border);border-radius:10px;background:var(--ced-surface-subtle);min-width:0;max-width:100%;box-sizing:border-box}
        .ced-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px 16px;min-width:0}
        .ced-stat{min-width:0}
        .ced-k{display:block;font-size:11px;color:var(--ced-muted);margin-bottom:4px;line-height:1.35}
        .ced-v{display:block;font-size:13px;line-height:1.45;overflow-wrap:anywhere;word-break:break-word}
        .ced-hint,.ced-balance,.ced-muted,.ced-details summary,.ced-list-name,.ced-list-amount{overflow-wrap:anywhere;word-break:break-word}
        .ced-hint{font-size:12px;color:var(--ced-muted);line-height:1.5;margin:0}
        .ced-balance{display:flex;align-items:flex-start;gap:10px;padding:10px 12px;border:1px solid var(--ced-border);border-radius:8px;background:var(--ced-surface);min-width:0;max-width:100%}
        .ced-balance-label{flex:0 0 auto;display:inline-flex;align-items:center;padding:3px 8px;border-radius:999px;border:1px solid var(--ced-border);background:var(--ced-surface-subtle);font-size:10px;font-weight:700;line-height:1;letter-spacing:.04em;text-transform:uppercase;color:var(--ced-muted);white-space:nowrap}
        .ced-balance-text{margin:0;font-size:12px;line-height:1.5;min-width:0;flex:1 1 auto}
        .ced-balance.ced-ok{border-color:color-mix(in srgb, var(--ced-ok) 28%, var(--ced-border));background:color-mix(in srgb, var(--ced-ok) 7%, var(--ced-surface))}
        .ced-balance.ced-ok .ced-balance-label{color:var(--ced-ok);border-color:color-mix(in srgb, var(--ced-ok) 30%, var(--ced-border));background:color-mix(in srgb, var(--ced-ok) 10%, var(--ced-surface))}
        .ced-balance.ced-warn{border-color:color-mix(in srgb, var(--ced-warn) 28%, var(--ced-border));background:color-mix(in srgb, var(--ced-warn) 7%, var(--ced-surface))}
        .ced-balance.ced-warn .ced-balance-label{color:var(--ced-warn);border-color:color-mix(in srgb, var(--ced-warn) 30%, var(--ced-border));background:color-mix(in srgb, var(--ced-warn) 10%, var(--ced-surface))}
        .ced-muted{font-size:12px;color:var(--ced-muted)}
        .ced-ok{color:var(--ced-ok)}
        .ced-warn{color:var(--ced-warn)}
        .ced-actions{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        .ced-btn{appearance:none;border:1px solid var(--ced-border);background:var(--ced-surface);color:var(--ced-text);font:inherit;font-size:13px;font-weight:600;line-height:1;padding:9px 14px;border-radius:8px;cursor:pointer;transition:background .15s,border-color .15s,color .15s;max-width:100%}
        .ced-btn:hover{background:var(--ced-surface-subtle)}
        .ced-btn:focus-visible{outline:2px solid color-mix(in srgb, var(--ced-primary) 45%, transparent);outline-offset:2px}
        .ced-btn:disabled{opacity:.55;cursor:not-allowed}
        .ced-btn-primary{background:var(--ced-primary);border-color:var(--ced-primary);color:var(--ced-primary-text)}
        .ced-btn-primary:hover:not(:disabled){background:var(--ced-primary-hover);border-color:var(--ced-primary-hover)}
        .ced-btn-secondary{background:var(--ced-surface);color:var(--ced-text)}
        .ced-details{margin-top:10px;min-width:0;max-width:100%}
        .ced-details summary{cursor:pointer;display:flex;gap:6px;align-items:center;flex-wrap:wrap;font-size:13px;font-weight:500;color:var(--ced-text);padding:2px 0}
        .ced-list{display:block;border:1px solid var(--ced-border);border-radius:8px;margin-top:8px;background:var(--ced-surface);min-width:0;max-width:100%;width:100%;overflow:hidden}
        .ced-list-row{display:flex;justify-content:space-between;gap:6px 12px;padding:10px 12px;border-bottom:1px solid var(--ced-border);font-size:12px;color:var(--ced-text);align-items:flex-start;flex-wrap:wrap}
        .ced-list-row:last-child{border-bottom:0}
        .ced-list-name{min-width:0;flex:1 1 auto}
        .ced-list-amount{flex:0 0 auto;margin-left:auto;white-space:nowrap;text-align:right;font-variant-numeric:tabular-nums}        .ced-table-wrap,.ced-scroll{display:block;overflow-x:auto;overflow-y:auto;border:1px solid var(--ced-border);border-radius:8px;margin-top:8px;background:var(--ced-surface);min-width:0;max-width:100%;width:100%;box-sizing:border-box;-webkit-overflow-scrolling:touch}
        .ced-scroll{max-height:300px;overflow:auto}
        .ced-scroll-preview{max-height:260px;overflow:auto}
        .ced-table{width:100%;min-width:480px;table-layout:fixed;border-collapse:collapse;font-size:12px;color:var(--ced-text)}
        .ced-table th,.ced-table td{padding:8px 10px;border-bottom:1px solid var(--ced-border);text-align:left;vertical-align:middle;overflow-wrap:anywhere;word-break:break-word}
        .ced-row-selectable{cursor:pointer}
        .ced-row-selectable:hover{background:color-mix(in srgb, var(--ced-primary) 7%, transparent)}
        .ced-table th{position:sticky;top:0;background:var(--ced-surface-subtle);z-index:1;color:var(--ced-text)}
        .ced-num{text-align:right}
        .ced-dialog{display:none;margin:auto;border:1px solid var(--ced-border);border-radius:14px;padding:0;width:min(1060px,96vw);max-height:92vh;overflow:hidden;background:var(--ced-surface);color:var(--ced-text);color-scheme:light}
        .ced-dialog[open]{display:flex;flex-direction:column}
        .ced-dialog::backdrop{background:rgba(0,0,0,.45)}
        .ced-dialog-head,.ced-dialog-foot{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;padding:16px 20px;border-bottom:1px solid var(--ced-border);background:var(--ced-surface);flex:0 0 auto;z-index:2}
        .ced-dialog-foot{border-top:1px solid var(--ced-border);border-bottom:0;align-items:center;flex-wrap:wrap}
        .ced-dialog-body{flex:1 1 auto;min-height:0;overflow:auto}
        .ced-dialog-head h3{margin:0;font-size:18px;color:var(--ced-text)}
        .ced-dialog-head p{margin:4px 0 0;font-size:12px;color:var(--ced-muted)}
        .ced-x{border:1px solid var(--ced-border);background:var(--ced-surface);color:var(--ced-text);border-radius:8px;width:32px;height:32px;cursor:pointer}
        .ced-grid{display:grid;grid-template-columns:1fr 1fr;background:var(--ced-surface);min-height:0}
        .ced-panel{padding:18px;min-width:0;background:var(--ced-surface)}
        .ced-panel-right{border-left:1px solid var(--ced-border)}
        .ced-panel h4{margin:0 0 10px;font-size:14px;color:var(--ced-text)}
        .ced-switch,.ced-tools{display:flex;gap:6px;flex-wrap:wrap;margin:8px 0}
        .ced-switch button,.ced-tools button{font-size:12px;padding:6px 9px;border:1px solid var(--ced-border);background:var(--ced-surface);color:var(--ced-text);border-radius:7px;cursor:pointer}
        .ced-switch button.is-active{color:#166534;background:#f0fdf4;border-color:#86efac}
        .ced-input{width:100%;border:1px solid var(--ced-border);border-radius:7px;padding:8px 10px;font:inherit;font-size:13px;background:var(--ced-surface);color:var(--ced-text);min-height:36px}
        .ced-input::placeholder{color:var(--ced-muted)}
        .ced-input-money{max-width:130px;text-align:right;margin-left:auto}
        .ced-totals{background:var(--ced-surface-subtle);border:1px solid var(--ced-border);border-radius:8px;padding:10px 12px;margin:12px 0 16px}
        .ced-totals div{display:flex;justify-content:space-between;gap:8px;padding:5px 0;font-size:13px}
        .ced-preview-head{display:flex;justify-content:space-between;gap:8px;align-items:center;flex-wrap:wrap}
        .ced-preview-head h4{margin:0}
        .dark .ced{
            --ced-surface:#111827;
            --ced-surface-subtle:#1f2937;
            --ced-border:#374151;
            --ced-text:#f3f4f6;
            --ced-muted:#9ca3af;
            --ced-primary:#16a34a;
            --ced-primary-hover:#22c55e;
            --ced-primary-text:#052e16;
            --ced-warn:#fbbf24;
            --ced-ok:#4ade80;
            color-scheme:dark;
        }
        .dark .ced .ced-switch button.is-active{color:#86efac;background:#052e16;border-color:#166534}
        .dark .ced .ced-dialog{color-scheme:dark}
        @media(max-width:900px){.ced-grid{grid-template-columns:1fr}.ced-panel-right{border-left:0;border-top:1px solid var(--ced-border)}}
        @media(max-width:640px){.ced-stats{grid-template-columns:1fr}.ced-card{padding:12px}.ced-actions .ced-btn{width:100%;justify-content:center}.ced-balance{flex-direction:column;gap:8px}}
    </style>
</div>
