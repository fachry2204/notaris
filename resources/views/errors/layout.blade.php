<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('code') · Notaris Digital</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;700;800&display=swap" rel="stylesheet">
    <style>
        :root { --ivory:#FBF8F1; --card:#FFFDF8; --line:#EAE3D2; --ink:#17120A; --muted:#766D5D; --gold:#C99A3D; --gold-deep:#8A6420; --green:#064636; color-scheme: light; }
        *{box-sizing:border-box}
        html,body{margin:0;min-height:100%}
        body{background:var(--ivory);color:var(--ink);font:15px/1.6 "Plus Jakarta Sans",system-ui,-apple-system,"Segoe UI",sans-serif;padding:max(16px, env(safe-area-inset-top)) max(16px, env(safe-area-inset-right)) max(16px, env(safe-area-inset-bottom)) max(16px, env(safe-area-inset-left));display:flex;flex-direction:column}
        header{display:flex;align-items:center;gap:12px;max-width:960px;width:100%;margin:0 auto;padding:12px 0}
        .mono{width:44px;height:44px;border-radius:12px;background:#12110E;border:1px solid #6E5729;display:grid;place-items:center;color:#F5D77A;font:800 18px Georgia,serif;flex-shrink:0}
        .brand b{display:block;font-size:14px;letter-spacing:.04em;color:var(--green)}
        .brand span{font-size:12px;color:var(--muted)}
        main{flex:1;display:grid;place-items:center;padding:24px 0}
        .card{width:100%;max-width:720px;background:var(--card);border:1px solid var(--line);border-radius:28px;padding:clamp(24px,5vw,44px);box-shadow:0 18px 40px rgba(60,44,14,.08);position:relative;overflow:hidden}
        .card::before{content:"";position:absolute;inset:0 0 auto 0;height:6px;background:linear-gradient(90deg,#E7C873,var(--gold),#8A6420)}
        .code{font:800 clamp(56px,14vw,96px)/1 Georgia,"Times New Roman",serif;color:var(--gold-deep);letter-spacing:-.02em;margin:0}
        .eyebrow{font-size:12px;font-weight:800;letter-spacing:.14em;text-transform:uppercase;color:var(--gold-deep);margin:18px 0 6px}
        h1{font:700 clamp(24px,4vw,32px)/1.2 Georgia,"Times New Roman",serif;margin:0 0 10px;text-wrap:balance}
        .lead{color:var(--muted);margin:0;max-width:56ch;text-wrap:pretty}
        .detail{margin-top:18px;padding:12px 14px;border-radius:14px;background:#FBF6EA;border:1px solid #EFE2C2;color:#6B4A00;font-size:13px;overflow-wrap:anywhere}
        .actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:26px}
        a.btn,button.btn{display:inline-flex;align-items:center;justify-content:center;min-height:48px;padding:0 22px;border-radius:14px;font:800 14px/1 "Plus Jakarta Sans",system-ui,sans-serif;text-decoration:none;cursor:pointer;border:1px solid transparent}
        .btn-primary{background:var(--green);color:#fff;box-shadow:0 8px 18px rgba(6,70,54,.18)}
        .btn-line{background:#fff;color:var(--ink);border-color:#E2D8C6}
        a.btn:focus-visible,button.btn:focus-visible{outline:3px solid #C99A3D;outline-offset:3px}
        footer{max-width:960px;width:100%;margin:0 auto;padding:12px 0 4px;color:var(--muted);font-size:12px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
        @media (prefers-reduced-motion: no-preference){ .card{animation:rise .35s ease-out both} @keyframes rise{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:none}} }
    </style>
</head>
<body>
    <header>
        <div class="mono" aria-hidden="true">NR</div>
        <div class="brand"><b>Notaris Digital</b><span>Kantor Notaris Salfa Novia Roza, S.H., M.Kn</span></div>
    </header>
    <main>
        <section class="card" role="alert" aria-labelledby="error-title">
            <p class="code" aria-hidden="true">@yield('code')</p>
            <p class="eyebrow">@yield('eyebrow')</p>
            <h1 id="error-title">@yield('title')</h1>
            <p class="lead">@yield('message')</p>
            @hasSection('detail')
                <p class="detail">@yield('detail')</p>
            @endif
            <div class="actions">
                @yield('actions')
            </div>
        </section>
    </main>
    <footer>
        <span>Butuh bantuan? Hubungi administrator kantor.</span>
        <span>Kode error: @yield('code')</span>
    </footer>
</body>
</html>
