{{-- Gedeelde look van de admin. Alleen vormgeving. Vaste betekenis: groen is afhalen, lichtblauw is verzenden (altijd met pictogram en woord), rood is de laatste, definitieve stap (de afhaalmail is groen, net als de afhaalknop in de lijst). --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700;9..40,800&display=swap" rel="stylesheet">
    <style>
        :root {
            --blauw: #16264d; --blauw-licht: #26386a; --rood: #d63447; --rood-diep: #b91c1c;
            --inkt: #1a1a2e; --grijs: #565b6b; --lijn: #dfe3ea; --rand: #8b93a5;
            --gekozen: #e8edf6; --hover: #f1f5fa;
            --afhalen: #dcfce7; --afhalen-inkt: #14532d; --verzenden: #e0f2fe; --verzenden-inkt: #075985;
            --goed: #166534; --breed: 1440px; --marge: clamp(16px, 2.4vw, 36px);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        [hidden] { display: none !important; }
        body { font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif; font-size: 15px; line-height: 1.4; background: #fff; color: var(--inkt); min-height: 100vh; }
        a { color: inherit; }
        a:hover { color: var(--rood); }
        h1, h2 { font-size: 24px; font-weight: 800; letter-spacing: -.02em; line-height: 1.2; }
        h3 { font-size: 19px; font-weight: 800; line-height: 1.25; }
        button, input, select, textarea { font: inherit; color: inherit; }
        :focus-visible { outline: 3px solid #0369a1; outline-offset: 2px; }

        /* Kop met logo en menu */
        .top { background: #fff; padding: 0 var(--marge); }
        .top-in { display: flex; flex-wrap: wrap; align-items: center; gap: 0 30px; max-width: var(--breed); min-height: 68px; margin: 0 auto; }
        .merk { display: flex; align-items: center; gap: 10px; margin-right: auto; font-size: 20px; font-weight: 700; text-decoration: none; }
        .merk:hover { color: inherit; }
        .merk img { display: block; height: 40px; width: auto; }
        .merk span span { color: var(--rood); }
        .top-nav { display: flex; flex-wrap: wrap; gap: 0 26px; }
        .top-nav a { display: flex; align-items: center; gap: 8px; min-height: 68px; border: solid transparent; border-width: 4px 0; font-size: 16px; font-weight: 600; text-decoration: none; }
        .top-nav a.actief { border-bottom-color: var(--rood); }
        .quote-count { min-width: 20px; padding: 0 5px; border-radius: 4px; background: var(--rood); color: #fff; font-size: 13px; line-height: 20px; text-align: center; }
        .top-rest { display: flex; flex-wrap: wrap; align-items: center; gap: 0 20px; color: var(--grijs); font-size: 14px; }
        .top-rest a, .top-rest button { padding: 12px 0; border: 0; background: none; text-decoration: underline; cursor: pointer; }
        .top-rest button:hover { color: var(--rood); }
        .streep { max-width: var(--breed); height: 4px; margin: 0 auto 26px; background: var(--blauw); }

        .container { max-width: calc(var(--breed) + 2 * var(--marge)); margin: 0 auto; padding: 0 var(--marge) 60px; }
        .paginakop { margin-bottom: 18px; overflow-wrap: anywhere; }

        /* Meldingen */
        .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 16px; font-weight: 600; overflow-wrap: anywhere; }
        .alert-success { background: #dcfce7; color: #14532d; }
        .alert-error { background: #fee2e2; color: #991b1b; }
        .alert-off { background: #fef3c7; color: #713f12; }
        .alert-info { background: #e0f2fe; color: #075985; }

        /* Cijfers op een rij */
        .stats { display: flex; flex-wrap: wrap; gap: 18px 50px; margin-bottom: 26px; }
        .stat-card .label { font-size: 14px; font-weight: 600; color: var(--grijs); }
        .stat-card .value { font-size: 34px; font-weight: 800; letter-spacing: -.03em; line-height: 1.15; font-variant-numeric: tabular-nums; }
        .stat-card .sub { font-size: 13px; color: var(--grijs); }

        /* Onderdelen van een pagina */
        .card { margin-bottom: 36px; }
        .card-header { display: flex; align-items: center; justify-content: space-between; gap: 8px 14px; flex-wrap: wrap; margin-bottom: 8px; }
        .card-body p { margin-bottom: 12px; }
        .card-body p:last-child { margin-bottom: 0; }
        .facts { display: grid; grid-template-columns: max-content minmax(0, 1fr); margin-bottom: 18px; }
        .facts dt, .facts dd { padding: 8px 0; border-bottom: 1px solid var(--lijn); }
        .facts dt { padding-right: 24px; color: var(--grijs); }
        .facts dd { font-weight: 600; overflow-wrap: anywhere; }
        .note { white-space: pre-line; font-weight: 400 !important; background: var(--verzenden); border-radius: 6px; padding: 12px 14px !important; }
        .muted { color: var(--grijs); font-size: 13px; }
        .mono { font-size: 13px; font-variant-numeric: tabular-nums; }
        code { background: var(--hover); padding: 1px 6px; border-radius: 4px; font: inherit; }
        .empty { padding: 30px 12px; font-size: 17px; }

        /* Knoppen: donkerblauw is de hoofdknop, rood alleen de laatste, definitieve stap */
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; min-height: 44px; padding: 8px 16px; border: 1px solid var(--rand); border-radius: 6px; background: #fff; color: var(--inkt); font-weight: 600; line-height: 1.25; text-decoration: none; cursor: pointer; transition: background .15s, border-color .15s; }
        .btn:hover { border-color: var(--blauw); color: var(--inkt); }
        .btn[disabled] { opacity: .5; cursor: not-allowed; }
        .btn svg { width: 16px; height: 16px; flex: none; }
        .btn-primary { background: var(--blauw); border-color: var(--blauw); color: #fff; font-weight: 700; }
        .btn-primary:hover { background: var(--blauw-licht); color: #fff; }
        .btn-definitief { background: var(--rood); border-color: var(--rood); color: #fff; font-weight: 700; }
        .btn-definitief:hover { background: var(--rood-diep); border-color: var(--rood-diep); color: #fff; }
        .btn-afhalen { background: var(--afhalen-inkt); border-color: var(--afhalen-inkt); color: #fff; font-weight: 700; }
        .btn-afhalen:hover { background: var(--goed); border-color: var(--goed); color: #fff; }
        .btn-danger { border-color: var(--rood); color: var(--rood-diep); }
        .btn-danger:hover { border-color: var(--rood-diep); color: var(--rood-diep); }
        .btn-small { min-height: 38px; padding: 6px 13px; font-size: 14px; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 16px; }

        /* Velden: altijd wit met donkere tekst */
        .veld { display: block; width: 100%; min-height: 44px; padding: 8px 12px; border: 1px solid var(--rand); border-radius: 6px; background: #fff; color: var(--inkt); }
        textarea.veld { resize: vertical; }
        /* Safari tekent een keuzelijst anders zelf, kleiner dan de velden en knoppen ernaast */
        select.veld { -webkit-appearance: none; appearance: none; padding-right: 34px; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' fill='none' stroke='%231a1a2e' stroke-width='2'%3E%3Cpath d='m1 1 5 5 5-5'/%3E%3C/svg%3E") no-repeat right 12px center; }

        /* Tabellen */
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: separate; border-spacing: 0; font-variant-numeric: tabular-nums; }
        th, td { text-align: left; padding: 11px 12px; }
        th { padding-top: 10px; padding-bottom: 10px; border-bottom: 2px solid var(--blauw); color: var(--grijs); font-size: 13px; font-weight: 600; white-space: nowrap; }
        td { border-bottom: 1px solid var(--lijn); vertical-align: middle; transition: background .15s; }
        td.msg { color: var(--grijs); overflow-wrap: anywhere; }
        .badge { font-weight: 700; white-space: nowrap; }
        .badge-new, .badge-failed { color: var(--rood-diep); }
        .badge-expired { color: var(--grijs); }
        .badge-paid, .badge-succeeded { color: var(--goed); }
        .checks { list-style: none; }
        .checks li { display: grid; grid-template-columns: 7rem 1fr; gap: 12px; padding: 10px 0; border-bottom: 1px solid var(--lijn); }
        .checks .hint { color: var(--grijs); font-size: 14px; }

        /* Regels waar je op kunt klikken; in de regel staat altijd ook een echte link */
        .klikbaar tbody tr { cursor: pointer; }
        .klikbaar tbody tr:hover td { background: var(--hover); }
        .klikbaar tbody tr.gekozen td { background: var(--gekozen); }

        /* Bladeren */
        .pagination { display: flex; justify-content: center; flex-wrap: wrap; gap: 6px; padding: 20px 0; }
        .pagination a, .pagination span { display: flex; align-items: center; justify-content: center; min-width: 40px; min-height: 40px; padding: 0 12px; border-radius: 6px; font-weight: 600; text-decoration: none; }
        .pagination a:hover { background: var(--hover); }
        .pagination span { color: var(--grijs); }
        .pagination .current { background: var(--blauw); color: #fff; }

        /* Zijpaneel */
        .paneel { position: fixed; top: 0; right: 0; bottom: 0; z-index: 5; width: min(100%, 470px); overflow-y: auto; overscroll-behavior: contain; background: #fff; border-left: 1px solid var(--blauw); box-shadow: -16px 0 40px rgba(22,38,77,.18); animation: schuif .25s ease-out; }
        @keyframes schuif { from { transform: translateX(100%); } }
        .paneel-kop { position: sticky; top: 0; z-index: 1; display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; padding: 18px 16px 18px 26px; background: var(--blauw); color: #fff; }
        .paneel-kop div { min-width: 0; }
        .paneel-kop h2 { overflow-wrap: anywhere; }
        .paneel-kop h2:focus { outline: none; }
        .paneel-kop span { color: #d5dcec; }
        .paneel-sluit { display: flex; align-items: center; justify-content: center; flex: none; color: #fff; text-decoration: none; width: 44px; height: 44px; border: 0; border-radius: 6px; background: none; font-size: 26px; line-height: 1; cursor: pointer; }
        .paneel-sluit:hover { background: var(--blauw-licht); color: #fff; }
        .paneel-sluit:focus-visible { outline-color: #fff; }
        .paneel-tussenkop { margin-bottom: 4px; }
        .paneel-in { padding: 22px 26px 40px; }
        .paneel .facts { grid-template-columns: 110px minmax(0, 1fr); }
        .paneel .facts dt { padding-right: 10px; }

        @media (max-width: 900px) {
            .top-in { padding-top: 12px; }
            .top-nav { order: 1; width: 100%; }
            .top-nav a { min-height: 48px; border-top-width: 0; }
        }
        @media (max-width: 700px) {
            .top-in { gap: 0 12px; }
            .top-rest { display: contents; }
            .top-rest > * { color: var(--grijs); font-size: 13px; }
            .top-rest .user-info { order: 1; width: 100%; }
            .top-nav { order: 2; justify-content: space-between; gap: 0 8px; }
            .top-nav a { gap: 4px; font-size: 14px; }
            .facts { grid-template-columns: minmax(90px, max-content) minmax(0, 1fr); }
            .facts dt { padding-right: 14px; }
            .paneel { border-left: 0; }
            .paneel-in { padding-left: 16px; padding-right: 16px; }
            .paneel-kop { padding-left: 16px; padding-right: 8px; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
        }
    </style>
