<x-layouts.layout-terminal title=" | {{ __('Agent Demo Title') }}">

    <style>
        .agent-wrap { max-width: 1100px; margin: 0 auto; padding: 8rem 2rem 4rem; }
        .agent-tickets { display: flex; gap: 1rem; flex-wrap: wrap; margin: 1.5rem 0 2rem; }
        .agent-ticket {
            flex: 1; min-width: 240px; text-align: left; cursor: pointer;
            background: var(--bg-terminal); border: 1px solid var(--border);
            border-radius: 8px; padding: 1rem 1.25rem; color: var(--text);
            font-family: var(--font-mono); transition: all .25s;
        }
        .agent-ticket:hover { border-color: var(--green-mid); }
        .agent-ticket.active { border-color: var(--green); box-shadow: 0 0 16px var(--green-dim); }
        .agent-ticket:disabled { opacity: .5; cursor: not-allowed; }
        .agent-ticket .t-id { color: var(--text-muted); font-size: .7rem; text-transform: uppercase; letter-spacing: .08em; }
        .agent-ticket .t-name { display: block; margin-top: .35rem; color: var(--green); font-size: .9rem; }
        .agent-ticket .t-desc { display: block; margin-top: .25rem; color: var(--text-muted); font-size: .8rem; }

        .agent-panel-label { color: var(--text-muted); font-size: .7rem; text-transform: uppercase; letter-spacing: .1em; margin: 1.5rem 0 .6rem; }

        .agent-flow { display: flex; align-items: stretch; gap: .5rem; flex-wrap: wrap; min-height: 70px; }
        .agent-flow:empty::after { content: '—'; color: var(--text-muted); }
        .flow-node {
            background: var(--bg-terminal); border: 1px solid var(--border); border-radius: 6px;
            padding: .55rem .75rem; font-size: .72rem; color: var(--text); display: flex; flex-direction: column; gap: .15rem;
            opacity: 0; transform: translateY(6px); transition: all .35s;
        }
        .flow-node.show { opacity: 1; transform: translateY(0); }
        .flow-node.running { border-color: var(--amber); box-shadow: 0 0 10px rgba(255,184,0,.25); }
        .flow-node.done { border-color: var(--green); }
        .flow-node.goal { border-color: var(--green-mid); }
        .flow-node.reject { border-color: #ff5c5c; box-shadow: 0 0 10px rgba(255,92,92,.25); }
        .flow-node .n-lbl { color: var(--text-muted); font-size: .6rem; text-transform: uppercase; letter-spacing: .06em; }
        .flow-arrow { align-self: center; color: var(--green-mid); }

        .agent-terminal { background: #000; border: 1px solid var(--border); border-radius: 8px; padding: 1rem; min-height: 220px; max-height: 420px; overflow-y: auto; font-size: .82rem; line-height: 1.7; }
        .agent-terminal .ln { white-space: pre-wrap; word-break: break-word; }
        .agent-terminal .pfx-agent { color: var(--green); }
        .agent-terminal .pfx-tool { color: #5b8def; }
        .agent-terminal .pfx-res { color: var(--text-muted); }
        .agent-terminal .pfx-dec { color: var(--amber); }
        .agent-terminal .pfx-err { color: #ff5c5c; }
        .agent-terminal .json { color: var(--text-muted); }

        .agent-badge { display: inline-block; margin-top: 1rem; padding: .4rem .8rem; border-radius: 4px; font-size: .8rem; font-weight: 700; letter-spacing: .05em; }
        .agent-badge.approved { color: var(--green); border: 1px solid var(--green); }
        .agent-badge.rejected { color: #ff5c5c; border: 1px solid #ff5c5c; }
        .agent-badge.incomplete { color: var(--amber); border: 1px solid var(--amber); }
    </style>

    <section class="agent-wrap">
        <div class="section-label reveal visible">{{ __('Agent Demo Label') }}</div>
        <h2 class="section-title reveal visible">{{ __('Agent Demo Title') }}</h2>
        <p class="section-desc reveal visible">{{ __('Agent Demo Desc') }}</p>

        <div class="agent-panel-label">{{ __('Agent Select Case') }}</div>
        <div class="agent-tickets" id="agentTickets">
            <button class="agent-ticket" data-case="A">
                <span class="t-id">CASO A</span>
                <span class="t-name">{{ __('Agent Case A Label') }}</span>
                <span class="t-desc">{{ __('Agent Case A Desc') }}</span>
            </button>
            <button class="agent-ticket" data-case="B">
                <span class="t-id">CASO B</span>
                <span class="t-name">{{ __('Agent Case B Label') }}</span>
                <span class="t-desc">{{ __('Agent Case B Desc') }}</span>
            </button>
        </div>

        <div class="agent-panel-label">{{ __('Agent Plan Label') }}</div>
        <div class="agent-flow" id="agentFlow"></div>

        <div class="agent-panel-label">{{ __('Agent Log Label') }}</div>
        <div class="agent-terminal" id="agentTerminal"></div>

        <div id="agentBadgeWrap"></div>
    </section>

    <script>
        const I18N = {
            running:    @json(__('Agent Running')),
            decision:   @json(__('Agent Decision')),
            goal:       @json(__('Agent Goal')),
            approved:   @json(__('Agent Outcome Approved')),
            rejected:   @json(__('Agent Outcome Rejected')),
            incomplete: @json(__('Agent Outcome Incomplete')),
            connError:  @json(__('Agent ConnError')),
        };
        const LANG = document.documentElement.lang.substring(0, 2);

        const tickets  = document.getElementById('agentTickets');
        const flow     = document.getElementById('agentFlow');
        const terminal = document.getElementById('agentTerminal');
        const badgeWrap = document.getElementById('agentBadgeWrap');
        let busy = false;

        const sleep = ms => new Promise(r => setTimeout(r, ms));

        function escapeHtml(t) {
            return String(t).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');
        }
        function jsonInline(obj) {
            return escapeHtml(JSON.stringify(obj));
        }
        function addLine(pfxClass, pfx, body) {
            const div = document.createElement('div');
            div.className = 'ln';
            div.innerHTML = `<span class="${pfxClass}">[${pfx}]</span> ${body}`;
            terminal.appendChild(div);
            terminal.scrollTop = terminal.scrollHeight;
        }
        function addArrow() {
            if (!flow.children.length) return;
            const a = document.createElement('span');
            a.className = 'flow-arrow';
            a.textContent = '→';
            flow.appendChild(a);
        }
        function addNode(cssClass, label, title) {
            addArrow();
            const node = document.createElement('div');
            node.className = `flow-node ${cssClass}`;
            node.innerHTML = `<span class="n-lbl">${escapeHtml(label)}</span>${escapeHtml(title)}`;
            flow.appendChild(node);
            requestAnimationFrame(() => node.classList.add('show'));
            return node;
        }

        async function replayTrace(trace) {
            flow.innerHTML = '';
            terminal.innerHTML = '';
            badgeWrap.innerHTML = '';

            addNode('goal show', I18N.goal, '🎯 ' + trace.objective.slice(0, 60) + (trace.objective.length > 60 ? '…' : ''));
            await sleep(500);

            let lastToolNode = null;
            for (const step of trace.steps) {
                if (step.type === 'thinking') {
                    addLine('pfx-agent', 'agent', escapeHtml(step.text));
                } else if (step.type === 'tool_call') {
                    addLine('pfx-tool', 'tool', `→ ${escapeHtml(step.tool)}(<span class="json">${jsonInline(step.input)}</span>)`);
                    lastToolNode = addNode('running', 'herramienta', '⚙ ' + step.tool);
                } else if (step.type === 'tool_result') {
                    addLine('pfx-res', '↩', `<span class="json">${jsonInline(step.output)}</span>`);
                    if (lastToolNode) { lastToolNode.classList.remove('running'); lastToolNode.classList.add('done'); }
                } else if (step.type === 'final_decision') {
                    const reject = step.outcome === 'reembolso_rechazado';
                    addNode(reject ? 'reject' : 'done', I18N.decision, (reject ? '⛔ ' : '✓ ') + I18N.decision);
                    addLine('pfx-dec', 'decisión', escapeHtml(step.text));
                }
                await sleep(750);
            }

            const map = { reembolso_aprobado: ['approved', I18N.approved], reembolso_rechazado: ['rejected', I18N.rejected], incompleto: ['incomplete', I18N.incomplete] };
            const [cls, label] = map[trace.outcome] || map.incompleto;
            badgeWrap.innerHTML = `<span class="agent-badge ${cls}">${escapeHtml(label)}</span>`;
        }

        async function runCase(caseId, button) {
            if (busy) return;
            busy = true;
            [...tickets.children].forEach(b => b.disabled = true);
            tickets.querySelectorAll('.agent-ticket').forEach(b => b.classList.remove('active'));
            button.classList.add('active');

            flow.innerHTML = '';
            badgeWrap.innerHTML = '';
            terminal.innerHTML = '';
            addLine('pfx-agent', 'sys', escapeHtml(I18N.running));

            try {
                const res = await fetch('/api/agent-demo/run', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ case: caseId, lang: LANG }),
                });
                const data = await res.json();
                if (!res.ok) {
                    terminal.innerHTML = '';
                    addLine('pfx-err', 'error', escapeHtml(data.error || I18N.connError));
                } else {
                    await replayTrace(data);
                }
            } catch (e) {
                terminal.innerHTML = '';
                addLine('pfx-err', 'error', escapeHtml(I18N.connError));
                console.error(e);
            }

            [...tickets.children].forEach(b => b.disabled = false);
            busy = false;
        }

        tickets.querySelectorAll('.agent-ticket').forEach(btn => {
            btn.addEventListener('click', () => runCase(btn.dataset.case, btn));
        });
    </script>

</x-layouts.layout-terminal>
