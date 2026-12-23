{{-- Gedeelde look van de admin. Alleen vormgeving. Vaste betekenis: geel is afhalen, cyaan is verzenden, rood is te doen. --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Mono:wght@500&family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700;9..40,800;9..40,900&display=swap" rel="stylesheet">
    <style>
        :root {
            --inkt: #17172b; --inkt-licht: #25253f; --rood: #e63946; --rood-diep: #c01f2e;
            --cyaan: #12b5ea; --cyaan-licht: #e3f6fd; --geel: #ffd21f; --geel-licht: #fff7d1;
            --papier: #f1f0ec; --lijn: #d9d7cf; --grijs: #5f5e6b; --breed: 1400px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif; background: var(--papier); min-height: 100vh; color: var(--inkt); line-height: 1.5; }
        body.smal { --breed: 1100px; }
        a { color: inherit; }
        :focus-visible { outline: 3px solid var(--cyaan); outline-offset: 2px; }

        /* Kop met rasterpunten */
        .top { position: relative; overflow: hidden; background: var(--inkt); color: white; padding-bottom: 104px; }
        .top::before { content: ""; position: absolute; top: 0; right: 0; width: 900px; height: 408px; background: url('/admin-raster.svg') right top / 900px 408px no-repeat; pointer-events: none; }
        .smal .top::before { right: -260px; }
        .top-in { position: relative; max-width: var(--breed); margin: 0 auto; padding: 18px 24px 0; }
        .top-rij { display: flex; align-items: center; gap: 8px; }
        .merk { display: flex; align-items: center; gap: 12px; margin-right: auto; font-size: 17px; font-weight: 700; }
        .merk img { height: 34px; width: auto; display: block; }
        .user-info { font-size: 14px; padding: 8px 14px; background: var(--inkt); border-radius: 99px; white-space: nowrap; }
        .top-nav { display: flex; align-items: center; gap: 2px; background: var(--inkt); padding: 4px; border-radius: 24px; }
        .top-nav form { display: contents; }
        .top-nav a, .top-nav button { color: white; text-decoration: none; padding: 8px 13px; border: 0; border-radius: 99px; background: none; font-family: inherit; font-size: 14px; font-weight: 500; line-height: 1.5; white-space: nowrap; cursor: pointer; transition: background .2s; }
        .top-nav a:hover, .top-nav button:hover { background: #3a3a58; }
        .top-nav a.actief { background: white; color: var(--inkt); font-weight: 700; }
        .top h1 { font-size: clamp(34px, 4.4vw, 58px); font-weight: 900; letter-spacing: -.045em; line-height: 1; padding-top: 34px; overflow-wrap: anywhere; }
        .quote-count { display: inline-block; min-width: 20px; padding: 0 6px; margin-left: 4px; border-radius: 99px; background: var(--rood); color: white; font-size: 12px; font-weight: 700; text-align: center; line-height: 20px; }

        .container { position: relative; max-width: var(--breed); margin: -68px auto 0; padding: 0 24px 40px; }

        /* Meldingen */
        .alert { padding: 14px 20px; border-radius: 14px; margin-bottom: 16px; font-size: 14px; font-weight: 500; box-shadow: 0 10px 26px -14px rgba(23,23,43,.4); }
        .alert-success { background: #c9f0d8; color: #0c4a27; }
        .alert-error { background: #ffd9dc; color: #7d101b; }
        .alert-off { background: #ffe58a; color: #4d3b00; }
        .alert-info { background: var(--cyaan-licht); color: #064e68; }

        /* Tellers */
        .stats { display: grid; grid-template-columns: 1.5fr 1fr 1fr 1fr; gap: 14px; margin-bottom: 22px; }
        .stat-card { position: relative; overflow: hidden; background: white; border-radius: 18px; padding: 16px 20px 14px; box-shadow: 0 10px 26px -12px rgba(23,23,43,.35); transition: transform .25s; }
        .stat-card:hover { transform: translateY(-4px); }
        .stat-card .label { font-size: 14px; font-weight: 600; }
        .stat-card .value { font-size: 54px; font-weight: 900; letter-spacing: -.05em; line-height: 1.05; font-variant-numeric: tabular-nums; }
        .stat-card .sub { font-size: 13px; }
        .stat-card.rood { background: var(--rood); color: white; }
        .stat-card.cyaan { background: var(--cyaan); }
        .stat-card.inkt { background: var(--inkt-licht); color: white; }
        .stat-card svg { position: absolute; right: 16px; bottom: 12px; width: 62px; height: 62px; opacity: .28; }

        /* Vellen */
        .card { background: white; border-radius: 20px; box-shadow: 0 14px 40px -24px rgba(23,23,43,.4); overflow: hidden; margin-bottom: 22px; }
        .card-header { display: flex; align-items: center; justify-content: space-between; gap: 8px 14px; flex-wrap: wrap; padding: 16px 22px; }
        .card-header h2 { font-size: 22px; font-weight: 800; letter-spacing: -.02em; }
        .card-body { padding: 4px 22px 22px; }
        .card-body p { margin-bottom: 12px; }
        .card-body p:last-child { margin-bottom: 0; }
        .facts { display: grid; grid-template-columns: max-content 1fr; gap: 7px 24px; margin-bottom: 16px; }
        .facts:last-child { margin-bottom: 0; }
        .facts dt { color: var(--grijs); font-size: 14px; }
        .facts dd { font-weight: 600; overflow-wrap: anywhere; }
        .note { white-space: pre-line; font-weight: 400 !important; background: var(--geel-licht); border-radius: 10px; padding: 10px 14px; }
        .muted { color: var(--grijs); font-size: 13px; }
        .mono { font-family: 'DM Mono', ui-monospace, Menlo, monospace; font-size: 13px; }
        code { background: var(--papier); padding: 1px 6px; border-radius: 5px; font-size: 13px; }
        .empty { padding: 48px 24px; text-align: center; color: var(--grijs); }

        /* Knoppen */
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 16px; border: 1px solid var(--lijn); border-radius: 10px; background: white; color: var(--inkt); font-family: inherit; font-size: 14px; font-weight: 600; text-decoration: none; cursor: pointer; transition: transform .15s, box-shadow .15s, background .15s; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 6px 12px -6px rgba(23,23,43,.45); }
        .btn:active { transform: none; box-shadow: none; }
        .btn[disabled] { opacity: .5; cursor: not-allowed; transform: none; box-shadow: none; }
        .btn svg { width: 16px; height: 16px; flex: none; }
        .btn-primary { background: var(--rood); border-color: var(--rood); color: white; }
        .btn-success { background: var(--cyaan); border-color: var(--cyaan); }
        .btn-danger { background: var(--rood-diep); border-color: var(--rood-diep); color: white; }
        .btn-small { padding: 7px 13px; font-size: 13px; }
        .actions { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; }

        /* Tabellen */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: 14px; }
        th, td { text-align: left; padding: 11px 22px; vertical-align: top; }
        th { color: var(--grijs); font-weight: 600; font-size: 13px; white-space: nowrap; }
        tbody tr:nth-child(odd) td { background: #faf9f6; }
        tbody td { transition: background .2s; }
        tbody tr:hover td { background: var(--cyaan-licht); }
        td.msg { color: var(--grijs); overflow-wrap: anywhere; }
        .badge { display: inline-block; padding: 3px 11px; border-radius: 99px; font-size: 12.5px; font-weight: 700; white-space: nowrap; }
        .badge-new { background: var(--rood); color: white; }
        .badge-quoted, .badge-running, .badge-requested { background: var(--cyaan); }
        .badge-expired { background: #dddbd4; }
        .badge-paid, .badge-succeeded { background: #1b7f46; color: white; }
        .badge-failed { background: var(--rood-diep); color: white; }
        h2 .badge { vertical-align: middle; letter-spacing: 0; }
        .checks { list-style: none; }
        .checks li { display: grid; grid-template-columns: 7rem 1fr; gap: 12px; padding: 10px 0; border-bottom: 2px dotted #cfcdc5; }
        .checks li:last-child { border-bottom: 0; }
        .checks .hint { color: var(--grijs); font-size: 14px; }

        @media (max-width: 1100px) {
            .top-rij { flex-wrap: wrap; }
            .top-nav { flex-wrap: wrap; }
            .stats { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 700px) {
            .top::before { opacity: .4; }
            .user-info { display: none; }
            .top-in, .container { padding-left: 14px; padding-right: 14px; }
            .stat-card .value { font-size: 42px; }
            .stat-card svg { width: 40px; height: 40px; }
            .facts { grid-template-columns: 1fr; gap: 0; }
            .facts dd { margin-bottom: 8px; }
            th, td { padding: 9px 12px; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
        }
    </style>
