    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'DM Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background: #f8f9fa;
            min-height: 100vh;
            color: #1a1a2e;
            line-height: 1.6;
        }
        .header {
            background: linear-gradient(135deg, #e63946 0%, #d62839 100%);
            color: white;
            padding: 1.5rem 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .header h1 { font-size: 1.5rem; font-weight: 700; }
        .header-right { display: flex; align-items: center; gap: 1.5rem; flex-wrap: wrap; }
        .header a { color: white; text-decoration: none; opacity: 0.9; }
        .header a:hover { opacity: 1; }
        .header .user-info { font-size: 14px; opacity: 0.9; }
        .container { max-width: 1000px; margin: 0 auto; padding: 2rem; }
        .card { background: white; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 1.5rem; overflow: hidden; }
        .card-header { padding: 1rem 1.5rem; border-bottom: 1px solid #e9ecef; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        .card-header h2 { font-size: 1.1rem; font-weight: 600; }
        .card-body { padding: 1.25rem 1.5rem; }
        .card-body p { margin-bottom: 0.75rem; }
        .card-body p:last-child { margin-bottom: 0; }
        .facts { display: grid; grid-template-columns: max-content 1fr; gap: 0.35rem 1.5rem; }
        .facts dt { color: #6c757d; font-size: 14px; }
        .facts dd { font-weight: 500; overflow-wrap: anywhere; }
        .note { white-space: pre-line; font-weight: 400; background: #f8f9fa; border-radius: 8px; padding: 0.6rem 0.8rem; }
        .btn {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 10px 16px; border-radius: 8px; border: none; cursor: pointer;
            font-family: inherit; font-size: 14px; font-weight: 600; text-decoration: none;
        }
        .btn-primary { background: #e63946; color: white; }
        .btn-primary:hover { background: #d62839; }
        .btn-secondary { background: #f8f9fa; color: #1a1a2e; border: 1px solid #dee2e6; }
        .btn-secondary:hover { background: #e9ecef; }
        .btn-small { padding: 6px 12px; font-size: 13px; }
        .alert { padding: 1rem 1.25rem; border-radius: 8px; margin-bottom: 1.5rem; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info { background: #e7f1ff; color: #084298; border: 1px solid #b6d4fe; }
        .table-wrap { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        th, td { text-align: left; padding: 0.7rem 1.5rem; border-bottom: 1px solid #f1f3f5; vertical-align: top; }
        th { color: #6c757d; font-weight: 600; font-size: 13px; white-space: nowrap; }
        tr:last-child td { border-bottom: none; }
        .muted { color: #6c757d; font-size: 13px; }
        .mono { font-family: ui-monospace, 'SF Mono', Menlo, monospace; font-size: 13px; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
        .badge-new { background: #fff3cd; color: #856404; }
        .badge-quoted { background: #e7f1ff; color: #084298; }
        .badge-expired { background: #f1f3f5; color: #6c757d; }
        .badge-paid { background: #d4edda; color: #155724; }
        .empty { padding: 3rem 1.5rem; text-align: center; color: #6c757d; }
        form .row { display: grid; grid-template-columns: 1fr 1fr; gap: 1rem; }
        form .field { margin-bottom: 1rem; }
        form label { display: block; font-size: 14px; font-weight: 600; margin-bottom: 4px; }
        form .hint { display: block; font-size: 13px; color: #6c757d; font-weight: 400; margin-top: 2px; }
        form input[type=text], form input[type=number], form select, form textarea {
            width: 100%; padding: 9px 12px; border: 1px solid #dee2e6; border-radius: 8px;
            font-family: inherit; font-size: 14px; background: white;
        }
        form textarea { min-height: 90px; resize: vertical; }
        form input:focus, form select:focus, form textarea:focus { outline: none; border-color: #e63946; }
        .money { position: relative; }
        .money span { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #6c757d; font-size: 14px; }
        .money input { padding-left: 28px !important; }
        .error { color: #c92a2a; font-size: 13px; margin-top: 3px; }
        .total-line { font-size: 15px; margin: 0.25rem 0 1rem; }
        .total-line strong { font-size: 18px; }
        .link-box { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
        .link-box input { flex: 1; min-width: 240px; padding: 8px 10px; border: 1px solid #dee2e6; border-radius: 8px; font-size: 13px; font-family: ui-monospace, 'SF Mono', Menlo, monospace; background: #f8f9fa; }
        @media (max-width: 700px) {
            .container { padding: 1rem; }
            .facts { grid-template-columns: 1fr; gap: 0; }
            .facts dd { margin-bottom: 0.5rem; }
            th, td { padding: 0.6rem 0.75rem; }
            form .row { grid-template-columns: 1fr; gap: 0; }
        }
    </style>
