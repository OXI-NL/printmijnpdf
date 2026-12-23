    @include('admin.partials.stijl')
    <style>
        form .row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        form .field { margin-bottom: 16px; }
        form label { display: block; font-size: 14px; font-weight: 700; margin-bottom: 5px; }
        form .hint { display: block; font-size: 13px; color: var(--grijs); font-weight: 400; margin-top: 2px; }
        form input[type=text], form input[type=number], form select, form textarea {
            width: 100%; padding: 10px 13px; border: 2px solid var(--lijn); border-radius: 10px;
            font-family: inherit; font-size: 15px; background: white;
        }
        form textarea { min-height: 90px; resize: vertical; }
        form input:focus, form select:focus, form textarea:focus { outline: none; border-color: var(--cyaan); }
        .money { position: relative; }
        .money span { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--grijs); font-size: 15px; }
        .money input { padding-left: 30px !important; }
        .error { color: var(--rood-diep); font-size: 13px; font-weight: 600; margin-top: 3px; }
        .total-line { font-size: 15px; background: var(--inkt); color: white; border-radius: 14px; padding: 12px 18px; }
        .total-line strong { font-size: 28px; font-weight: 900; letter-spacing: -.04em; }
        .total-line .muted { color: inherit; }
        .link-box { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .link-box input { flex: 1; min-width: 240px; padding: 9px 12px; border: 1px solid var(--lijn); border-radius: 10px; font-size: 13px; font-family: 'DM Mono', ui-monospace, Menlo, monospace; background: var(--papier); }
        nav[role=navigation] svg { width: 20px; height: 20px; }
        @media (max-width: 700px) {
            form .row { grid-template-columns: 1fr; gap: 0; }
        }
    </style>
