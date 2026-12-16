<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="ath-cal"
        x-on:keydown.window="onKey($event)"
        wire:key="cal-{{ md5(json_encode($getExisting())) }}"
        x-data="{
            state: $wire.$entangle('{{ $getStatePath() }}'),
            edits: $wire.$entangle('{{ \Illuminate\Support\Str::beforeLast($getStatePath(), '.') }}.departure_edits'),
            existing: @js($getExisting()),
            statuses: @js(\App\Support\Options::DEPARTURE_STATUS),
            seats: {{ $getSeats() }},
            days: {{ (int) ($getTripDays() ?: 1) }},
            today: '{{ \App\Support\Dates::today() }}',
            y: {{ \App\Support\Dates::now()->year }},
            m: {{ \App\Support\Dates::now()->month - 1 }},
            names: ['January','February','March','April','May','June','July','August','September','October','November','December'],
            wd: ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'],
            pad(n) { return String(n).padStart(2, '0') },
            iso(y, m, d) { return y + '-' + this.pad(m + 1) + '-' + this.pad(d) },
            utc(s) { const p = s.split('-'); return new Date(Date.UTC(+p[0], +p[1] - 1, +p[2])) },
            fromUtc(dt) { return dt.getUTCFullYear() + '-' + this.pad(dt.getUTCMonth() + 1) + '-' + this.pad(dt.getUTCDate()) },
            plus(s, n) { const d = this.utc(s); d.setUTCDate(d.getUTCDate() + n); return this.fromUtc(d) },
            isoWeek(s) { const d = this.utc(s); const day = (d.getUTCDay() + 6) % 7; d.setUTCDate(d.getUTCDate() - day + 3); const first = new Date(Date.UTC(d.getUTCFullYear(), 0, 4)); return 1 + Math.round(((d - first) / 86400000 - 3 + ((first.getUTCDay() + 6) % 7)) / 7) },
            monthKey(i) { const t = this.m + i; return { y: this.y + Math.floor(t / 12), m: ((t % 12) + 12) % 12 } },
            panel(i) {
                const { y, m } = this.monthKey(i);
                const count = new Date(Date.UTC(y, m + 1, 0)).getUTCDate();
                const lead = (new Date(Date.UTC(y, m, 1)).getUTCDay() + 6) % 7;
                const cells = [];
                for (let k = 0; k < lead; k++) cells.push(null);
                for (let d = 1; d <= count; d++) cells.push(this.iso(y, m, d));
                while (cells.length % 7) cells.push(null);
                const weeks = [];
                for (let r = 0; r < cells.length; r += 7) {
                    const row = cells.slice(r, r + 7);
                    const first = row.find(Boolean);
                    weeks.push({ number: this.isoWeek(first), cells: row, monday: this.plus(first, -((this.utc(first).getUTCDay() + 6) % 7)) });
                }
                return { y, m, title: this.names[m] + ' ' + y, weeks, count };
            },
            picked(s) { return (this.state || []).includes(s) },
            past(s) { return s < this.today },
            toggleSet(list) {
                const open = list.filter(s => !this.past(s));
                if (!open.length) return;
                const cur = new Set(this.state || []);
                const all = open.every(s => cur.has(s));
                open.forEach(s => all ? cur.delete(s) : cur.add(s));
                this.state = [...cur].sort();
            },
            toggle(s) { if (!this.past(s)) this.toggleSet([s]) },
            week(w) { this.toggleSet(Array.from({ length: 7 }, (_, k) => this.plus(w.monday, k))) },
            month(p) { this.toggleSet(Array.from({ length: p.count }, (_, k) => this.iso(p.y, p.m, k + 1))) },
            weekday(p, col) { const out = []; for (let d = 1; d <= p.count; d++) { const s = this.iso(p.y, p.m, d); if ((this.utc(s).getUTCDay() + 6) % 7 === col) out.push(s) } this.toggleSet(out) },
            onKey(e) {
                // left / right arrow = previous / next months, unless you are typing in a field or the calendar is hidden
                if ((e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') || e.altKey || e.ctrlKey || e.metaKey || e.shiftKey) return;
                const t = e.target;
                if (t && (t.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(t.tagName) || t.closest('[role=listbox], [role=dialog]'))) return;
                if (!this.$el.offsetParent) return;
                e.preventDefault();
                this.move(e.key === 'ArrowRight' ? 4 : -4);
            },
            visible(s) { const [y, m] = s.split('-').map(Number); const t = (y - this.y) * 12 + (m - 1 - this.m); return t >= 0 && t < 4 },
            show(s) { if (!this.visible(s)) { const [y, m] = s.split('-').map(Number); this.y = y; this.m = m - 1 } this.$refs.months.scrollIntoView({ behavior: 'smooth', block: 'center' }) },
            get range() { const a = this.monthKey(0), b = this.monthKey(3); return this.names[a.m].slice(0, 3) + ' ' + a.y + ' to ' + this.names[b.m].slice(0, 3) + ' ' + b.y },
            move(n) { const t = this.m + n; this.y += Math.floor(t / 12); this.m = ((t % 12) + 12) % 12 },
            clear() { this.state = (this.state || []).filter(s => this.past(s)) },
            vals(s) {
                const e = this.existing[s]; const ed = (this.edits || {})[s] || {};
                return {
                    capacity: ed.capacity !== undefined ? ed.capacity : (e ? e.capacity : this.seats),
                    status: ed.status !== undefined ? ed.status : (e ? e.status : 'available'),
                    note: ed.note !== undefined ? ed.note : (e ? (e.note ?? '') : ''),
                    price: ed.price !== undefined ? ed.price : (e ? e.price : null),
                };
            },
            setEdit(s, key, value) {
                if (key === 'price') value = (value === '' || value === null) ? null : Number(value);
                if (key === 'capacity') value = Math.max(0, parseInt(value) || 0);   // empty or 0 = no seat limit
                if (key === 'note') value = String(value || '').slice(0, 120);
                this.edits = { ...(this.edits || {}), [s]: { ...((this.edits || {})[s] || {}), [key]: value } };
            },
            get rows() {
                const pick = [...new Set((this.state || []).filter(s => !this.past(s)))].sort();
                return pick.map(s => {
                    const e = this.existing[s]; const v = this.vals(s);
                    const edited = !!e && (Number(v.capacity) !== Number(e.capacity) || v.status !== e.status || (v.note || '') !== (e.note || '') || (v.price ?? null) !== (e.price ?? null));
                    return { date: s, end: this.endOf(s), kind: !e ? 'new' : (edited ? 'edited' : 'saved'), booked: e ? e.booked : 0, ...v };
                });
            },
            limit: 40,
            get shown() { return this.rows.slice(0, this.limit) },
            nice(s) { const d = this.utc(s); return d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' }) },
            get upcoming() { return (this.state || []).filter(s => !this.past(s)).length },
            endOf(s) { return this.plus(s, this.days - 1) },
        }"
    >
        <div class="ath-cal-bar">
            <button type="button" class="ath-cal-nav" x-on:click="move(-4)" aria-label="Earlier months">&#8249;</button>
            <span class="ath-cal-sum"><b x-text="upcoming"></b> upcoming start dates selected &middot; showing <span x-text="range"></span></span>
            <button type="button" class="ath-cal-link" x-on:click="clear()" x-show="upcoming">Clear</button>
            <button type="button" class="ath-cal-nav" x-on:click="move(4)" aria-label="Later months">&#8250;</button>
        </div>

        <div class="ath-cal-months" x-ref="months">
            <template x-for="i in [0, 1, 2, 3]" :key="i">
                <div class="ath-cal-month">
                    <button type="button" class="ath-cal-title" x-text="panel(i).title" x-on:click="month(panel(i))" title="Select or clear the whole month"></button>
                    <div class="ath-cal-grid">
                        <span class="ath-cal-h ath-cal-wkh">Wk</span>
                        <template x-for="(n, col) in wd" :key="'h' + col">
                            <button type="button" class="ath-cal-h" x-text="n" x-on:click="weekday(panel(i), col)" :title="'Select every ' + n + ' this month'"></button>
                        </template>
                        <template x-for="w in panel(i).weeks" :key="w.monday + i">
                            <div class="ath-cal-row">
                                <button type="button" class="ath-cal-wk" x-text="w.number" x-on:click="week(w)" title="Select the whole week"></button>
                                <template x-for="(s, k) in w.cells" :key="k">
                                    <span class="ath-cal-cell">
                                        <button type="button" x-show="s" class="ath-cal-day"
                                            x-text="s ? Number(s.slice(8)) : ''"
                                            :class="{ 'is-on': s && picked(s), 'is-past': s && past(s), 'is-today': s === today }"
                                            :disabled="s && past(s)"
                                            :title="s ? (picked(s) ? 'Starts ' + s + ', ends ' + endOf(s) : s) : ''"
                                            x-on:click="toggle(s)"></button>
                                    </span>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>
        <p class="ath-cal-hint">Click a date to pick it. Click a week number, a month name or a weekday to pick them all (click again to clear). Each trip ends <b x-text="days - 1"></b> days after it starts ({{ (int) ($getTripDays() ?: 1) }} days in total). Use the left and right arrow keys to move between months. Nothing is saved until you press <b>Save changes</b>.</p>

        @if ($field->hasList())
        <div class="ath-dl" x-show="upcoming">
            <div class="ath-dl-head"><b>Departures (<span x-text="upcoming"></span>)</b></div>
            <div class="ath-dl-grid ath-dl-cols">
                <span>Start date</span><span>End date</span><span>Seats</span><span>Status</span><span>Text under status</span><span>Custom Price (USD)</span><span></span>
            </div>
            <template x-for="r in shown" :key="r.date">
                <div class="ath-dl-grid ath-dl-row" :class="'is-' + r.kind">
                    <span><button type="button" class="ath-cal-link" style="padding:0;text-align:left" x-text="nice(r.date)" x-on:click="show(r.date)" :title="visible(r.date) ? 'Shown in the calendar above' : 'Show this month in the calendar'"></button></span>
                    <span x-text="nice(r.end)"></span>
                    <span class="ath-dl-seats">
                        <input type="number" min="0" max="99" class="ath-dl-in" :value="r.capacity ? r.capacity : ''" placeholder="No limit" x-on:change="setEdit(r.date, 'capacity', $event.target.value)" aria-label="Seats">
                        <small x-show="r.booked" x-text="r.booked + ' booked'"></small>
                    </span>
                    <select class="ath-dl-in ath-dl-st" :class="'st-' + r.status" :value="r.status" x-on:change="setEdit(r.date, 'status', $event.target.value)" aria-label="Status">
                        <template x-for="(label, key) in statuses" :key="key"><option :value="key" :selected="key === r.status" x-text="label"></option></template>
                    </select>
                    <input type="text" maxlength="120" class="ath-dl-in" :value="r.note" placeholder="e.g. Only 4 spaces left" x-on:change="setEdit(r.date, 'note', $event.target.value)" aria-label="Text under the status">
                    <input type="number" min="0" step="1" class="ath-dl-in" :value="r.price" placeholder="Trip price" x-on:change="setEdit(r.date, 'price', $event.target.value)" aria-label="Price override">
                    <span class="ath-dl-act">
                        <b class="ath-dl-tag" x-show="r.kind === 'new'">Not saved yet</b>
                        <b class="ath-dl-tag ath-dl-tag-e" x-show="r.kind === 'edited'">Edited, not saved</b>
                        <button type="button" class="ath-dl-x" x-on:click="toggle(r.date)" title="Remove this date" aria-label="Remove this date">&times;</button>
                    </span>
                </div>
            </template>
            <div class="ath-dl-more" x-show="upcoming > limit">
                <button type="button" class="ath-cal-link" x-on:click="limit += 100">Show 100 more</button>
                <button type="button" class="ath-cal-link" x-on:click="limit = upcoming">Show all (<span x-text="upcoming - limit"></span> more)</button>
            </div>
        </div>
        @endif
    </div>
</x-dynamic-component>
